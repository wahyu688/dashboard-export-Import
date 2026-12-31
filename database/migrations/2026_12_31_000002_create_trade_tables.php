<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('source_id')->constrained()->restrictOnDelete();
            $table->string('filename');
            $table->char('file_hash', 64);
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('new_rows')->default(0);
            $table->unsignedInteger('revision_rows')->default(0);
            $table->unsignedInteger('duplicate_rows')->default(0);
            $table->unsignedInteger('conflict_rows')->default(0);
            $table->unsignedInteger('invalid_rows')->default(0);
            $table->timestamps();

            // Lapis pertama pencegah upload ganda: isi file yang identik ditolak.
            $table->unique(['source_id', 'file_hash']);
        });

        // Satu baris = satu data perdagangan (identitasnya), tanpa nilai.
        Schema::create('trade_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_id')->constrained('countries')->restrictOnDelete();
            $table->foreignId('partner_id')->constrained('countries')->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->enum('flow', ['export', 'import']);
            $table->foreignId('source_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('published_version_id')->nullable();
            $table->timestamps();

            // Lapis kedua: data yang sama dari sumber yang sama hanya boleh ada satu.
            $table->unique(
                ['reporter_id', 'partner_id', 'product_id', 'year', 'flow', 'source_id'],
                'uq_trade_business_key'
            );
            $table->index(['source_id', 'flow', 'year', 'partner_id'], 'ix_trade_partner');
            $table->index(['source_id', 'flow', 'year', 'product_id'], 'ix_trade_product');
        });

        // Setiap perubahan nilai menambah baris; baris lama tidak pernah ditimpa.
        Schema::create('trade_record_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trade_record_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('version_no');
            $table->decimal('value_usd', 20, 2);
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('base_version_id')->nullable()
                ->constrained('trade_record_versions')->restrictOnDelete();
            $table->foreignId('import_batch_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('change_note', 500)->nullable();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            // Berisi id record hanya saat pending (selain itu NULL), sehingga unique index
            // menjamin maksimal satu usulan pending per data walau dua operator bersamaan.
            $table->unsignedBigInteger('pending_record_id')
                ->storedAs("CASE WHEN `status` = 'pending' THEN `trade_record_id` ELSE NULL END");

            $table->unique(['trade_record_id', 'version_no']);
            $table->unique(['id', 'trade_record_id']);
            $table->unique('pending_record_id');
            $table->index(['status', 'submitted_at']);
        });

        // FK gabungan: versi yang dipublikasikan harus milik record itu sendiri.
        Schema::table('trade_records', function (Blueprint $table) {
            $table->foreign(['published_version_id', 'id'], 'fk_trade_published_version')
                ->references(['id', 'trade_record_id'])->on('trade_record_versions')
                ->restrictOnDelete();
        });

        // Area penampungan: semua baris yang pernah dikirim, termasuk yang ditolak sistem.
        Schema::create('import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_batch_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('row_no');
            $table->json('raw')->nullable();
            $table->foreignId('reporter_id')->nullable()->constrained('countries')->restrictOnDelete();
            $table->foreignId('partner_id')->nullable()->constrained('countries')->restrictOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('year')->nullable();
            $table->enum('flow', ['export', 'import'])->nullable();
            $table->foreignId('source_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('value_usd', 20, 2)->nullable();
            $table->enum('result', ['new', 'revision', 'duplicate', 'conflict', 'invalid']);
            $table->string('message', 500)->nullable();
            $table->foreignId('trade_record_version_id')->nullable()->constrained()->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(
                ['reporter_id', 'partner_id', 'product_id', 'year', 'flow', 'source_id', 'value_usd'],
                'ix_import_rows_key'
            );
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('action', 60);
            $table->string('subject_type', 60);
            $table->unsignedBigInteger('subject_id');
            $table->json('properties')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['subject_type', 'subject_id']);
            $table->index('created_at');
        });

        $checks = [
            ['trade_records', 'ck_trade_year', 'year BETWEEN 1900 AND 2100'],
            ['trade_record_versions', 'ck_version_value', 'value_usd >= 0'],
            ['trade_record_versions', 'ck_version_reject_reason',
                "status <> 'rejected' OR (rejection_reason IS NOT NULL AND CHAR_LENGTH(TRIM(rejection_reason)) > 0)"],
            ['trade_record_versions', 'ck_version_not_self_reviewed',
                'reviewed_by IS NULL OR reviewed_by <> submitted_by'],
            ['trade_record_versions', 'ck_version_reviewed',
                "(status = 'pending') = (reviewed_by IS NULL)"],
        ];

        foreach ($checks as [$table, $name, $expression]) {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$expression})");
        }

        // Satu-satunya pintu baca untuk dashboard, API, dan agregasi: satu baris per data,
        // selalu versi terakhir yang sudah disetujui.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW published_trades AS
            SELECT r.id AS trade_record_id, r.reporter_id, rc.name AS reporter, rc.iso3 AS reporter_iso3,
                   r.partner_id, pc.name AS partner, pc.iso3 AS partner_iso3,
                   r.product_id, p.hs_code, p.name AS product,
                   r.year, r.flow, r.source_id, s.code AS source_code, s.name AS source, s.data_group,
                   v.id AS version_id, v.version_no, v.value_usd, v.reviewed_at AS published_at
            FROM trade_records r
            JOIN trade_record_versions v ON v.id = r.published_version_id
            JOIN countries rc ON rc.id = r.reporter_id
            JOIN countries pc ON pc.id = r.partner_id
            JOIN products p ON p.id = r.product_id
            JOIN sources s ON s.id = r.source_id
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS published_trades');
        Schema::table('trade_records', fn (Blueprint $table) => $table->dropForeign('fk_trade_published_version'));
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('import_rows');
        Schema::dropIfExists('trade_record_versions');
        Schema::dropIfExists('trade_records');
        Schema::dropIfExists('import_batches');
    }
};
