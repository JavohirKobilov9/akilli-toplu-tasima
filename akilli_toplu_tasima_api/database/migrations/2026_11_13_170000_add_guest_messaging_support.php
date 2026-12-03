<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hesapsız misafirin kendi şikayeti için mesajlaşabilmesi:
     * - complaints.guest_token_hash : takip kodunun SHA-256 özeti (kod yalnızca misafirin cihazında kalır)
     * - complaint_messages.sender_id artık boş olabilir (misafir mesajı)
     */
    public function up(): void
    {
        Schema::table('complaints', function (Blueprint $table) {
            $table->string('guest_token_hash', 64)->nullable()->index();
        });

        DB::statement('ALTER TABLE complaint_messages ALTER COLUMN sender_id DROP NOT NULL');
    }

    public function down(): void
    {
        DB::table('complaint_messages')->whereNull('sender_id')->delete();
        DB::statement('ALTER TABLE complaint_messages ALTER COLUMN sender_id SET NOT NULL');

        Schema::table('complaints', function (Blueprint $table) {
            $table->dropColumn('guest_token_hash');
        });
    }
};
