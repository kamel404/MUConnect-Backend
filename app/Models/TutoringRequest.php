<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TutoringRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'offer_id',
        'student_id',
        'message',
        'status',
    ];

    public function offer()
    {
        return $this->belongsTo(TutoringOffer::class, 'offer_id');
    }

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }
}
