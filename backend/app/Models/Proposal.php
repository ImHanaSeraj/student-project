<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Proposal extends Model
{
    protected $fillable = [
        'student_id',
        'supervisor_id',
        'title',
        'short_description',
        'objectives',
        'project_description',
        'methodology',
        'start_date',
        'expected_end_date',
        'beneficiary_community',
        'required_facilities',
        'additional_explanations',
        'status',
        'revision_stage',
        'submitted_at',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'expected_end_date' => 'date',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }

    public function keywords(): HasMany
    {
        return $this->hasMany(ProposalKeyword::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(ProposalApproval::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(ProposalFile::class);
    }
}
