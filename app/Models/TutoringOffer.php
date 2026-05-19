<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TutoringOffer extends Model
{
    use HasFactory;

    protected $fillable = [
        'tutor_id',
        'course_id',
        'title',
        'description',
        'grade_achieved',
        'mode',
        'availability',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function tutor()
    {
        return $this->belongsTo(User::class, 'tutor_id');
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function requests()
    {
        return $this->hasMany(TutoringRequest::class, 'offer_id');
    }
}
