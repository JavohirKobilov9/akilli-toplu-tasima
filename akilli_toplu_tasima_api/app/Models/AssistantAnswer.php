<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Belediyenin panelden yazdığı hazır cevap (anahtar sözcükler virgülle ayrılır).
class AssistantAnswer extends Model
{
    protected $fillable = ['title', 'keywords', 'answer', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
