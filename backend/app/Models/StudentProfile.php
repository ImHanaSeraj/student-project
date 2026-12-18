<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentProfile extends Model
{
    protected $fillable = [
        'user_id',
        'student_id',
        'academic_group',
        'semester_of_entry',
        'field_of_study',
        'specialization',
        'degree_level',
        'education_system',
        'admission_year',
        'completed_credits',
        'postal_address',
        'landline',
        'mobile',
    ];

    protected function casts(): array
    {
        return [
            'admission_year' => 'integer',
            'completed_credits' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
