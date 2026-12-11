<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Asistana sorulan sorular. Kullanıcı bilgisi tutulmaz; yalnızca metin, sonuç ve geri bildirim.
        Schema::create('assistant_logs', function (Blueprint $table) {
            $table->id();
            $table->string('question', 300);
            $table->string('question_norm', 300)->index();
            $table->boolean('answered')->default(true);
            $table->boolean('helpful')->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });

        // Belediyenin panelden eklediği cevaplar: anahtar sözcük geçince bu cevap verilir.
        Schema::create('assistant_answers', function (Blueprint $table) {
            $table->id();
            $table->string('title', 100);
            $table->string('keywords', 500);
            $table->text('answer');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_answers');
        Schema::dropIfExists('assistant_logs');
    }
};
