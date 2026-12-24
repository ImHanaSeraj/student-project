<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const TARGET_EMAIL = 'student@test.com';
    private const EXPECTED_TEST_NAME = 'Test Student';
    private const EXPECTED_TEST_ROLE = 'student';
    private const EXPECTED_TEST_STUDENT_ID = 'TEST-STUDENT-001';
    private const ANONYMIZED_LABEL = 'Anonymized Test Account';

    /**
     * One-off privacy correction for the known legacy test account. Query
     * Builder keeps this deployment migration self-contained; runtime models
     * and lifecycle services are intentionally not booted from migrations.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'is_anonymized')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->boolean('is_anonymized')->default(false);
            });
        }
        if (!Schema::hasTable('blocked_account_emails')) {
            Schema::create('blocked_account_emails', function (Blueprint $table): void {
                $table->char('email_hash', 64)->primary();
                $table->timestamp('created_at')->useCurrent();
            });
        }

        DB::transaction(function (): void {
            DB::table('blocked_account_emails')->updateOrInsert(
                ['email_hash' => hash('sha256', self::TARGET_EMAIL)],
                ['created_at' => now()],
            );
            $matches = DB::table('users')
                ->whereRaw('LOWER(email) = ?', [self::TARGET_EMAIL])
                ->lockForUpdate()
                ->get(['id', 'name', 'email', 'role', 'roles', 'is_anonymized']);

            if ($matches->count() > 1) {
                throw new RuntimeException('Multiple case variants of the test-student account exist; manual review is required.');
            }
            if ($matches->isEmpty() || (bool) $matches->first()->is_anonymized) {
                return;
            }

            $account = $matches->first();
            $accountRoles = $account->roles === null
                ? null
                : json_decode((string) $account->roles, true);
            $rolesMatchTestIdentity = $accountRoles === [self::EXPECTED_TEST_ROLE]
                || ($account->roles === null && $account->role === self::EXPECTED_TEST_ROLE);
            if (
                $account->name !== self::EXPECTED_TEST_NAME
                || $account->role !== self::EXPECTED_TEST_ROLE
                || !$rolesMatchTestIdentity
            ) {
                throw new RuntimeException('The target email does not match the known test-student identity; manual review is required.');
            }

            $profile = Schema::hasTable('student_profiles')
                ? DB::table('student_profiles')->where('user_id', $account->id)->first()
                : null;
            if (
                !$profile
                || !Schema::hasColumn('student_profiles', 'student_id')
                || $profile->student_id !== self::EXPECTED_TEST_STUDENT_ID
            ) {
                throw new RuntimeException('The target profile does not match the known test-student marker; manual review is required.');
            }

            $sensitiveValues = array_values(array_filter([
                $account->name,
                $account->email,
                $profile->student_id ?? null,
                $profile->postal_address ?? null,
                $profile->landline ?? null,
                $profile->mobile ?? null,
            ], fn ($value) => is_string($value) && trim($value) !== ''));

            $replacementEmail = 'anonymized-test-student-'.$account->id.'@invalid.invalid';
            $suffix = 1;
            while (DB::table('users')->whereRaw('LOWER(email) = ?', [strtolower($replacementEmail)])->exists()) {
                $replacementEmail = 'anonymized-test-student-'.$account->id.'-'.$suffix.'@invalid.invalid';
                $suffix++;
            }

            // Keep the business roles intact: role changes can invalidate
            // RelationshipInstance predicates, while is_active is only an
            // access gate and intentionally does not end relationship history.
            // This migration is self-contained and does not invoke app services.
            DB::table('users')->where('id', $account->id)->update([
                'name' => self::ANONYMIZED_LABEL,
                'email' => $replacementEmail,
                'password' => Hash::make(Str::random(64)),
                'is_active' => false,
                'is_anonymized' => true,
                'email_verified_at' => null,
                'remember_token' => null,
                'updated_at' => now(),
            ]);

            if ($profile && Schema::hasTable('student_profiles')) {
                $profileRedactions = [];
                foreach (['student_id', 'postal_address', 'landline', 'mobile'] as $column) {
                    if (Schema::hasColumn('student_profiles', $column)) $profileRedactions[$column] = null;
                }
                if ($profileRedactions !== []) {
                    DB::table('student_profiles')->where('user_id', $account->id)->update($profileRedactions);
                }
            }

            // Revoke credentials and sessions, while retaining all durable history.
            if (Schema::hasTable('personal_access_tokens')) {
                DB::table('personal_access_tokens')
                    ->where('tokenable_type', 'App\\Models\\User')
                    ->where('tokenable_id', $account->id)
                    ->delete();
            }
            if (Schema::hasTable('password_reset_tokens')) {
                DB::table('password_reset_tokens')
                    ->whereRaw('LOWER(email) = ?', [strtolower($account->email)])
                    ->delete();
            }
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $account->id)->delete();
            }

            $this->redactActivityLogs((int) $account->id, $sensitiveValues);
            $this->redactProposalHistory((int) $account->id, $sensitiveValues);
            $this->redactNotifications((int) $account->id, $sensitiveValues);
        });
    }

    private function redactActivityLogs(int $userId, array $sensitiveValues): void
    {
        if (!Schema::hasTable('activity_logs')) return;

        $logs = DB::table('activity_logs')
            ->where(function ($query) use ($userId): void {
                $query->where('actor_id', $userId)
                    ->orWhere(function ($target) use ($userId): void {
                        $target->whereIn('target_type', ['user', 'App\\Models\\User'])
                            ->where('target_id', $userId);
                    });
            })
            ->get(['id', 'description', 'target_type', 'target_id', 'target_label', 'metadata']);

        foreach ($logs as $log) {
            $isUserTarget = in_array($log->target_type, ['user', 'App\\Models\\User'], true)
                && (int) $log->target_id === $userId;
            DB::table('activity_logs')->where('id', $log->id)->update([
                'description' => $this->redactText((string) $log->description, $sensitiveValues),
                'target_label' => $isUserTarget
                    ? self::ANONYMIZED_LABEL
                    : $this->redactNullableText($log->target_label, $sensitiveValues),
                'metadata' => $this->redactJson($log->metadata, $sensitiveValues),
            ]);
        }
    }

    private function redactProposalHistory(int $userId, array $sensitiveValues): void
    {
        if (Schema::hasTable('proposal_approvals')) {
            $approvals = DB::table('proposal_approvals')->where('reviewer_id', $userId)->get(['id', 'comments']);
            foreach ($approvals as $approval) {
                if ($approval->comments !== null) {
                    DB::table('proposal_approvals')->where('id', $approval->id)->update([
                        'comments' => $this->redactText((string) $approval->comments, $sensitiveValues),
                    ]);
                }
            }
        }

        if (Schema::hasTable('proposal_files')) {
            $files = DB::table('proposal_files')->where('uploaded_by', $userId)->get(['id', 'original_name']);
            foreach ($files as $file) {
                DB::table('proposal_files')->where('id', $file->id)->update([
                    'original_name' => $this->redactText((string) $file->original_name, $sensitiveValues),
                ]);
            }
        }

        if (Schema::hasTable('proposal_industry_events')) {
            $events = DB::table('proposal_industry_events')->where('actor_id', $userId)->get([
                'id', 'title', 'description', 'related_party', 'outcome',
            ]);
            foreach ($events as $event) {
                DB::table('proposal_industry_events')->where('id', $event->id)->update([
                    'actor_name' => self::ANONYMIZED_LABEL,
                    'title' => $this->redactNullableText($event->title, $sensitiveValues),
                    'description' => $this->redactNullableText($event->description, $sensitiveValues),
                    'related_party' => $this->redactNullableText($event->related_party, $sensitiveValues),
                    'outcome' => $this->redactNullableText($event->outcome, $sensitiveValues),
                ]);
            }
        }
    }

    private function redactNotifications(int $userId, array $sensitiveValues): void
    {
        if (!Schema::hasTable('internal_notifications')) return;

        $notifications = DB::table('internal_notifications')->where('recipient_id', $userId)->get(['id', 'title', 'message']);
        foreach ($notifications as $notification) {
            DB::table('internal_notifications')->where('id', $notification->id)->update([
                'title' => $this->redactText((string) $notification->title, $sensitiveValues),
                'message' => $this->redactText((string) $notification->message, $sensitiveValues),
                'dedupe_key' => 'anonymized-notification-'.$notification->id,
            ]);
        }
    }

    private function redactJson(?string $json, array $sensitiveValues): ?string
    {
        if ($json === null) return null;
        $decoded = json_decode($json, true);
        if (json_last_error() !== JSON_ERROR_NONE) return $this->redactText($json, $sensitiveValues);

        return json_encode($this->redactValue($decoded, $sensitiveValues), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function redactValue(mixed $value, array $sensitiveValues): mixed
    {
        if (is_string($value)) return $this->redactText($value, $sensitiveValues);
        if (is_array($value)) {
            foreach ($value as $key => $item) $value[$key] = $this->redactValue($item, $sensitiveValues);
        }
        return $value;
    }

    private function redactNullableText(?string $value, array $sensitiveValues): ?string
    {
        return $value === null ? null : $this->redactText($value, $sensitiveValues);
    }

    private function redactText(string $value, array $sensitiveValues): string
    {
        return $sensitiveValues === [] ? $value : str_ireplace($sensitiveValues, self::ANONYMIZED_LABEL, $value);
    }

    public function down(): void
    {
        throw new LogicException('Test-account anonymization is permanent; account identity and access must not be restored.');
    }
};
