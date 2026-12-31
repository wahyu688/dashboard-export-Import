<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Peringkat produk di dashboard: index lama hanya memuat kolom filter, jadi baris tabelnya tetap dibaca
 * satu per satu. Dengan reporter dan versi terbit ikut di index, trade_records tidak perlu dibaca lagi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trade_records', function (Blueprint $table) {
            $table->index(['source_id', 'flow', 'year', 'product_id', 'reporter_id', 'published_version_id'], 'ix_trade_product_published');
        });
        Schema::table('trade_records', function (Blueprint $table) {
            $table->dropIndex('ix_trade_product');
        });
    }

    public function down(): void
    {
        Schema::table('trade_records', function (Blueprint $table) {
            $table->index(['source_id', 'flow', 'year', 'product_id'], 'ix_trade_product');
        });
        Schema::table('trade_records', function (Blueprint $table) {
            $table->dropIndex('ix_trade_product_published');
        });
    }
};
