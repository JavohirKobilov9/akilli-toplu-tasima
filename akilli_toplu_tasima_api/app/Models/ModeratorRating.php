<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ModeratorRating extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['score' => 'integer'];

    public function complaint()
    {
        return $this->belongsTo(Complaint::class);
    }
}
