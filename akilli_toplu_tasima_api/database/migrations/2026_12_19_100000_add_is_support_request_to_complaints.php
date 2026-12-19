<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Asistandan "yetkili ile iletişime geç" ile açılan talepler: şikayet gibi mesajlaşma, bildirim ve
    // puanlama akışını kullanır ama topluluk listelerinde ve analizlerde görünmez.
    public function up(): void
    {
        Schema::table('complaints', function (Blueprint $table) {
            $table->boolean('is_support_request')->default(false)->index();
        });
    }

    public function down(): void
    {
        Schema::table('complaints', function (Blueprint $table) {
            $table->dropColumn('is_support_request');
        });
    }
};
