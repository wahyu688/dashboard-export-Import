<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Riwayat pertanyaan. Yang disimpan adalah isian AI dan hasil pemeriksaannya, bukan angka jawaban:
     * angka selalu dihitung ulang dari data terbit saat halaman dibuka.
     */
    public function up(): void
    {
        Schema::create('ai_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('question', 300);
            $table->string('model', 60);
            $table->json('form');
            // Tepat satu yang terisi: query bila bisa dijawab, reason bila tidak.
            $table->json('query')->nullable();
            $table->string('reason', 30)->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_questions');
    }
};
