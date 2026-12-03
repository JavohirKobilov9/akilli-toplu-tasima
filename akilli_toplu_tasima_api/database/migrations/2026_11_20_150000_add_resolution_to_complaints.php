<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Çözüm notu ve şikayet edenin çözüm onayı.
     *
     * resolution_state: null (eski kayıt / çözüm yok), 'pending' (kullanıcı onayı bekleniyor),
     *                   'confirmed' (kullanıcı onayladı), 'auto_closed' (süre dolunca kapandı)
     */
    public function up(): void
    {
        Schema::table('complaints', function (Blueprint $table) {
            $table->text('resolution_note')->nullable();
            $table->string('resolution_state', 20)->nullable()->index();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('complaint_events', function (Blueprint $table) {
            // Çözüm notu ya da kullanıcının "çözülmedi" açıklaması
            $table->text('note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('complaint_events', function (Blueprint $table) {
            $table->dropColumn('note');
        });

        Schema::table('complaints', function (Blueprint $table) {
            $table->dropConstrainedForeignId('resolved_by');
            $table->dropColumn(['resolution_note', 'resolution_state', 'resolved_at']);
        });
    }
};
