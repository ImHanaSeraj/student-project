<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use LogicException;

class Proposal extends Model
{
    protected $fillable = [
        'student_id',
        'supervisor_id',
        'academic_group_id',
        'title',
        'academic_semester',
        'academic_year',
        'short_description',
        'objectives',
        'project_description',
        'methodology',
        'start_date',
        'expected_end_date',
        'beneficiary_community',
        'required_facilities',
        'additional_explanations',
        'submission_idempotency_key',
        'submission_payload_hash',
        'status',
        'revision_stage',
        'submitted_at',
        'approved_at',
    ];

    protected $hidden = [
        'submission_idempotency_key',
        'submission_payload_hash',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'expected_end_date' => 'date',
            'academic_semester' => 'integer',
            'academic_year' => 'integer',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Proposal $proposal): void {
            if (!$proposal->tracking_code) {
                $proposal->tracking_code = 'SP-'.Str::upper(Str::random(12));
            }
        });

        static::deleting(function (Proposal $proposal): void {
            if ($proposal->relationshipInstances()->exists()) {
                throw new LogicException('A proposal with relationship history cannot be deleted.');
            }
        });
    }

    public function academicGroup(): BelongsTo
    {
        return $this->belongsTo(AcademicGroup::class);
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

    public function industryEvents(): HasMany
    {
        return $this->hasMany(ProposalIndustryEvent::class)->orderBy('id');
    }

    public function relationshipInstances(): HasMany
    {
        return $this->hasMany(RelationshipInstance::class);
    }
}
