<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Şikayet sahibinin, mesajlaştığı moderatöre verdiği puan.
     * Her şikayet konuşması için tek değerlendirme vardır; sahibi sonradan değiştirebilir.
     * Rozetler saklanmaz, bu tablodan ve şikayet kayıtlarından hesaplanır.
     */
    public function up(): void
    {
        Schema::create('moderator_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complaint_id')->unique()->constrained('complaints')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('moderator_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('score');
            $table->string('comment', 500)->nullable();
            $table->timestamps();
            $table->index('moderator_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moderator_ratings');
    }
};
