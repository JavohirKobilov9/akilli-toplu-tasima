<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dahili notlar: belediye personelinin şikayet üzerine bıraktığı, şikayet edene
     * ve misafire hiçbir zaman gösterilmeyen notlar.
     */
    public function up(): void
    {
        Schema::create('complaint_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('complaint_id')->constrained('complaints')->cascadeOnDelete();
            // Yazan personel silinirse not kalır, yazar adı "Silinmiş personel" görünür.
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index(['complaint_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_notes');
    }
};
