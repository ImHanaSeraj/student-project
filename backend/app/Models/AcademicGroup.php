<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class AcademicGroup extends Model
{
    protected $fillable = [
        'name',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * Industry liaisons managing this academic group.
     */
    public function industryLiaisons(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class,
            'industry_liaison_academic_group',
            'academic_group_id',
            'industry_liaison_id'
        )->withTimestamps();
    }
}
