<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Başyöneticinin pasife aldığı hesaplar. frozen_at'ten farklıdır: dondurma kullanıcının
     * kendi isteğidir ve girişle kalkar; pasiflik yalnızca başyönetici tarafından kaldırılır.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('disabled_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('disabled_at');
        });
    }
};
