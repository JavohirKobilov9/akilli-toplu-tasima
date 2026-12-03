<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Şikayet geçmişi (zaman çizelgesi): oluşturulma ve durum değişiklikleri.
     */
    public function up(): void
    {
        Schema::create('complaint_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complaint_id')->constrained('complaints')->cascadeOnDelete();
            // Olayı yapan kullanıcı (personel). Hesapsız misafir / silinmiş kullanıcıda boş.
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            // 'created' veya 'status_changed'
            $table->string('type', 30);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30)->nullable();
            $table->timestamps();

            $table->index(['complaint_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_events');
    }
};
