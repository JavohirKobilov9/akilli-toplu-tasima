<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Şikayet edilen otobüsün plakası (isteğe bağlı). Boşluksuz, büyük harfle saklanır: 74ABC123.
    public function up(): void
    {
        Schema::table('complaints', function (Blueprint $table) {
            $table->string('vehicle_plate', 12)->nullable()->after('stop_id');
            $table->index('vehicle_plate');
        });
    }

    public function down(): void
    {
        Schema::table('complaints', function (Blueprint $table) {
            $table->dropIndex(['vehicle_plate']);
            $table->dropColumn('vehicle_plate');
        });
    }
};
