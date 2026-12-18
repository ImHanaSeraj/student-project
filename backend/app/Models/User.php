<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'roles',
        'academic_group',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'roles' => 'array',
        ];
    }

    /**
     * بررسی داشتن یک نقش
     */
    public function hasRole(string $role): bool
    {
        $userRoles = $this->roles ?? [];

        return in_array($role, $userRoles, true)
            || $this->role === $role;
    }

    /**
     * بررسی داشتن حداقل یکی از نقش‌های موردنیاز
     */
    public function hasAnyRole(...$roles): bool
    {
        foreach ($roles as $role) {
            if ($this->hasRole($role)) {
                return true;
            }
        }

        return false;
    }

    /**
     * تنظیم نقش‌های کاربر
     */
    public function assignRoles(array $roles): void
    {
        $allowedRoles = [
            'student',
            'supervisor',
            'department_head',
            'industry_liaison',
            'admin',
        ];

        $roles = array_values(array_unique($roles));

        foreach ($roles as $role) {
            if (!in_array($role, $allowedRoles, true)) {
                throw new \InvalidArgumentException(
                    "نقش نامعتبر است: {$role}"
                );
            }
        }

        if (empty($roles)) {
            throw new \InvalidArgumentException(
                'حداقل یک نقش باید برای کاربر انتخاب شود.'
            );
        }

        // نقش اصلی برای سازگاری با بخش‌های قدیمی
        $this->role = $roles[0];

        // ذخیره تمام نقش‌ها
        $this->roles = $roles;

        $this->save();
    }

    /**
     * Student profile.
     */
    public function studentProfile(): HasOne
    {
        return $this->hasOne(StudentProfile::class);
    }

    /**
     * Proposals submitted by this user.
     */
    public function submittedProposals(): HasMany
    {
        return $this->hasMany(Proposal::class, 'student_id');
    }

    /**
     * Proposals supervised by this user.
     */
    public function supervisedProposals(): HasMany
    {
        return $this->hasMany(Proposal::class, 'supervisor_id');
    }

    /**
     * Proposal reviews performed by this user.
     */
    public function proposalReviews(): HasMany
    {
        return $this->hasMany(ProposalApproval::class, 'reviewer_id');
    }

    /**
     * Files uploaded by this user.
     */
    public function uploadedFiles(): HasMany
    {
        return $this->hasMany(ProposalFile::class, 'uploaded_by');
    }

    /**
     * Academic groups managed by industry liaison.
     */
    public function managedAcademicGroups(): BelongsToMany
    {
        return $this->belongsToMany(
            AcademicGroup::class,
            'industry_liaison_academic_group',
            'industry_liaison_id',
            'academic_group_id'
        )->withTimestamps();
    }
}
