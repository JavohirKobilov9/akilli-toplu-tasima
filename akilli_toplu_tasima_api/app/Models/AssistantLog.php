<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Asistana sorulan bir soru (kullanıcıdan bağımsız, yalnızca iyileştirme için).
class AssistantLog extends Model
{
    public $timestamps = false;

    protected $fillable = ['question', 'question_norm', 'answered', 'helpful', 'handled_at', 'created_at'];

    protected $casts = ['answered' => 'boolean', 'helpful' => 'boolean', 'handled_at' => 'datetime', 'created_at' => 'datetime'];
}
