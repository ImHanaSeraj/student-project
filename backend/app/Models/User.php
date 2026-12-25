<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLES = [
        'student',
        'supervisor',
        'department_head',
        'industry_liaison',
        'admin',
    ];

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'roles',
        'academic_group',
        'academic_group_id',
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
            'is_anonymized' => 'boolean',
            'roles' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            if ($user->isDirty('email') && self::isBlockedEmail((string) $user->email)) {
                throw ValidationException::withMessages([
                    'email' => ['این نشانی برای یک حساب حذف‌شده رزرو شده و قابل استفادهٔ مجدد نیست.'],
                ]);
            }
        });
    }

    public static function isBlockedEmail(string $email): bool
    {
        if (!Schema::hasTable('blocked_account_emails')) return false;
        $emailHash = hash('sha256', strtolower(trim($email)));
        return DB::table('blocked_account_emails')->where('email_hash', $emailHash)->exists();
    }

    /**
     * Get the canonical role list, falling back to the legacy role column
     * only for accounts that predate/populate no roles array.
     */
    public function roleNames(): array
    {
        $assignedRoles = $this->roles;
        $sourceRoles = is_array($assignedRoles) && $assignedRoles !== []
            ? $assignedRoles
            : ($this->role ? [$this->role] : []);

        return array_values(array_unique(array_filter(
            $sourceRoles,
            fn ($role) => is_string($role) && in_array($role, self::ROLES, true),
        )));
    }

    /**
     * Check one role against the canonical multi-role list.
     */
    public function hasRole(string $role): bool
    {
        return in_array($role, $this->roleNames(), true);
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
        $roles = array_values(array_unique($roles));

        foreach ($roles as $role) {
            if (!in_array($role, self::ROLES, true)) {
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
     * Canonical group record for the legacy group-name key on this account.
     */
    public function academicGroup(): BelongsTo
    {
        return $this->belongsTo(AcademicGroup::class, 'academic_group_id');
    }

    /**
     * Student profile.
     */
    public function studentProfile(): HasOne
    {
        return $this->hasOne(StudentProfile::class);
    }

    /**
     * Resolve the user's group using the student's profile as its source of
     * truth when the account has a student role, with legacy fallback.
     */
    public function academicGroupName(): ?string
    {
        $profile = $this->studentProfile;
        $profileGroup = $profile?->academicGroup?->name ?: $profile?->academic_group;
        $accountGroup = $this->academicGroup?->name ?: $this->academic_group;

        if ($this->hasRole('student')) {
            return $profileGroup ?: $accountGroup;
        }

        return $accountGroup ?: $profileGroup;
    }

    /**
     * Resolve the canonical group ID using the same priority as the name.
     */
    public function academicGroupId(): ?int
    {
        $profile = $this->studentProfile;
        $profileGroupId = $profile?->academic_group_id;
        $accountGroupId = $this->academic_group_id;

        if ($this->hasRole('student')) {
            if ($profileGroupId) {
                return (int) $profileGroupId;
            }

            return $profile?->academic_group
                ? null
                : ($accountGroupId ? (int) $accountGroupId : null);
        }

        if ($accountGroupId) {
            return (int) $accountGroupId;
        }

        return $this->academic_group
            ? null
            : ($profileGroupId ? (int) $profileGroupId : null);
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

    /** Conversations this account is a fixed member of, independent of active panel role. */
    public function conversationMemberships(): HasMany
    {
        return $this->hasMany(ConversationMember::class, 'user_id');
    }

    public function conversations(): BelongsToMany
    {
        return $this->belongsToMany(
            Conversation::class,
            'conversation_members',
            'user_id',
            'conversation_id',
            'id',
            'id',
        )
            ->withPivot(['slot', 'joined_at'])
            ->withTimestamps();
    }

    public function sentMessages(): HasMany
    {
        return $this->hasMany(Message::class, 'sender_user_id');
    }

    public function ownedMessageAttachments(): HasMany
    {
        return $this->hasMany(MessageAttachment::class, 'owner_user_id');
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
