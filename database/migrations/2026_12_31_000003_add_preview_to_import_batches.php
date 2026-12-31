<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Upload dari halaman web melewati pratinjau dulu (committed_at kosong). Hanya file yang
     * sudah dikirim yang mengunci hash-nya, supaya pratinjau yang ditinggalkan tidak
     * menghalangi upload ulang.
     */
    public function up(): void
    {
        Schema::table('import_batches', function (Blueprint $table) {
            $table->index('source_id', 'ix_batch_source');
            $table->dropUnique(['source_id', 'file_hash']);
            // Satu file boleh memuat beberapa sumber; sumber per baris ada di import_rows.
            $table->unsignedBigInteger('source_id')->nullable()->change();
            $table->timestamp('committed_at')->nullable()->after('file_hash');
            $table->char('committed_hash', 64)->nullable()->unique()->after('committed_at');
        });

        DB::table('import_batches')->update([
            'committed_at' => DB::raw('created_at'),
            'committed_hash' => DB::raw('file_hash'),
        ]);

        DB::statement('ALTER TABLE import_batches ADD CONSTRAINT ck_batch_committed CHECK (
            (committed_at IS NULL AND committed_hash IS NULL)
            OR (committed_at IS NOT NULL AND committed_hash IS NOT NULL AND committed_hash = file_hash))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE import_batches DROP CONSTRAINT ck_batch_committed');
        Schema::table('import_batches', function (Blueprint $table) {
            $table->dropUnique(['committed_hash']);
            $table->dropColumn(['committed_hash', 'committed_at']);
            $table->unique(['source_id', 'file_hash']);
            $table->dropIndex('ix_batch_source');
        });
    }
};
