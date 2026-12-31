<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            // Nullable: sebagian label Trade Map (mis. "Caribbean Nes") bukan negara ber-kode ISO.
            $table->char('iso3', 3)->nullable()->unique();
            $table->string('name', 120)->unique();
            $table->timestamps();
        });

        // Ejaan nama negara di file sumber berbeda-beda; semuanya dipetakan ke satu negara.
        Schema::create('country_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('country_id')->constrained()->cascadeOnDelete();
            $table->string('alias', 150)->unique();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            // String, bukan integer: nol di depan ("0101") adalah bagian dari kode.
            $table->string('hs_code', 6)->unique();
            $table->string('name', 500);
            $table->timestamps();
        });

        // Sumber baru = satu baris baru di sini, tanpa mengubah tabel perdagangan.
        Schema::create('sources', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 120)->unique();
            // Hanya sumber dalam kelompok yang sama yang layak dibandingkan nilainya.
            $table->string('data_group', 30);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sources');
        Schema::dropIfExists('products');
        Schema::dropIfExists('country_aliases');
        Schema::dropIfExists('countries');
    }
};
