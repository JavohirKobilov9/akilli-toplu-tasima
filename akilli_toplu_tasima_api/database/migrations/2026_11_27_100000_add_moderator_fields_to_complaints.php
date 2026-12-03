<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * moderator_id    : şikayetle fiilen ilgilenen moderatör (ilk işlemde otomatik atanır)
     * moderator_reply : şikayet edene gösterilen resmi yanıt
     * updated_at zaten complaints tablosunda var.
     */
    public function up(): void
    {
        Schema::table('complaints', function (Blueprint $table) {
            $table->foreignId('moderator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('moderator_reply')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('complaints', function (Blueprint $table) {
            $table->dropConstrainedForeignId('moderator_id');
            $table->dropColumn('moderator_reply');
        });
    }
};
