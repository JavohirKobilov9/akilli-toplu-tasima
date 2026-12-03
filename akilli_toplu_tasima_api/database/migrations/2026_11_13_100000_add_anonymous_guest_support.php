<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hesapsız (doğrulamasız) misafir şikayet ve yorumları için:
     * - complaints.guest_name   : misafirin görünen adı
     * - complaint_comments.guest_name + user_id artık boş olabilir
     */
    public function up(): void
    {
        Schema::table('complaints', function (Blueprint $table) {
            $table->string('guest_name', 60)->nullable();
        });

        Schema::table('complaint_comments', function (Blueprint $table) {
            $table->string('guest_name', 60)->nullable();
        });

        DB::statement('ALTER TABLE complaint_comments ALTER COLUMN user_id DROP NOT NULL');
    }

    public function down(): void
    {
        DB::table('complaint_comments')->whereNull('user_id')->delete();
        DB::statement('ALTER TABLE complaint_comments ALTER COLUMN user_id SET NOT NULL');

        Schema::table('complaint_comments', function (Blueprint $table) {
            $table->dropColumn('guest_name');
        });

        Schema::table('complaints', function (Blueprint $table) {
            $table->dropColumn('guest_name');
        });
    }
};
