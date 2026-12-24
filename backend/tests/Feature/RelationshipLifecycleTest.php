<?php

namespace Tests\Feature;

use App\Models\AcademicGroup;
use App\Models\Proposal;
use App\Models\RelationshipInstance;
use App\Models\User;
use App\Services\Messaging\RelationshipLifecycleService;
use App\Services\Messaging\RelationshipResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

class RelationshipLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_relationship_ledger_has_restricting_foreign_keys_and_required_unique_episode_index(): void
    {
        $this->assertTrue(Schema::hasTable('relationship_instances'));
        foreach ([
            'public_id',
            'relationship_type',
            'participant_low_id',
            'participant_high_id',
            'proposal_id',
            'academic_group_id',
            'referral_event_id',
            'source_key',
            'episode_number',
            'started_at',
            'ended_at',
            'end_reason',
            'source_snapshot',
        ] as $column) {
            $this->assertTrue(Schema::hasColumn('relationship_instances', $column), "Missing {$column} column.");
        }

        $columns = collect(DB::select("PRAGMA table_info('relationship_instances')"));
        $this->assertSame(1, (int) $columns->firstWhere('name', 'proposal_id')->notnull);

        $foreignKeys = collect(DB::select("PRAGMA foreign_key_list('relationship_instances')"));
        foreach ([
            'participant_low_id' => 'users',
            'participant_high_id' => 'users',
            'proposal_id' => 'proposals',
            'academic_group_id' => 'academic_groups',
            'referral_event_id' => 'proposal_industry_events',
        ] as $column => $table) {
            $this->assertTrue(
                $foreignKeys->contains(fn ($foreignKey) => $foreignKey->from === $column && $foreignKey->table === $table),
                "{$column} must reference {$table}.",
            );
        }

        $indexes = collect(DB::select("PRAGMA index_list('relationship_instances')"));
        $this->assertTrue($indexes->contains(
            fn ($index) => $index->name === 'relationship_instances_source_episode_unique' && (int) $index->unique === 1,
        ));
    }

    public function test_resolver_finds_only_the_five_approved_relationship_types_and_uses_account_ids(): void
    {
        $group = $this->createGroup('Allowed relationship group');
        $student = $this->createUser(['student'], $group);
        // The legacy role column is not the active panel and must not mask the
        // additional assigned role in the canonical roles array.
        $supervisor = $this->createUser(['supervisor', 'industry_liaison'], $group, 'industry_liaison');
        $departmentHead = $this->createUser(['department_head'], $group);
        $liaison = $this->createUser(['industry_liaison']);
        $liaison->managedAcademicGroups()->sync([$group->id]);
        $admin = $this->createUser(['admin']);
        $proposal = $this->createProposal($student, $supervisor, $group, 'approved');
        $this->recordReferral($proposal, $departmentHead);

        $resolved = app(RelationshipResolver::class)->resolveForProposal($proposal->fresh());
        $types = array_values(array_unique(array_column($resolved, 'relationship_type')));
        sort($types);

        $this->assertSame([
            'industry_liaison_department_head',
            'industry_liaison_supervisor',
            'student_department_head',
            'student_supervisor',
            'supervisor_department_head',
        ], $types);
        $this->assertArrayNotHasKey('industry_liaison_student', $resolved);
        foreach ($resolved as $relationship) {
            $this->assertNotSame($relationship['participant_low_id'], $relationship['participant_high_id']);
            $this->assertLessThan($relationship['participant_high_id'], $relationship['participant_low_id']);
            $this->assertNotContains($admin->id, [
                $relationship['participant_low_id'],
                $relationship['participant_high_id'],
            ]);
        }

        $studentSupervisor = collect($resolved)->firstWhere('relationship_type', 'student_supervisor');
        $this->assertContains($supervisor->id, [
            $studentSupervisor['participant_low_id'],
            $studentSupervisor['participant_high_id'],
        ]);
    }

    public function test_industry_relationships_require_approved_referred_proposal_and_active_managed_group(): void
    {
        $group = $this->createGroup('Industry scope group');
        $student = $this->createUser(['student'], $group);
        $supervisor = $this->createUser(['supervisor'], $group);
        $departmentHead = $this->createUser(['department_head'], $group);
        $liaison = $this->createUser(['industry_liaison']);
        $liaison->managedAcademicGroups()->sync([$group->id]);
        $proposal = $this->createProposal($student, $supervisor, $group, 'supervisor_approved');
        $resolver = app(RelationshipResolver::class);

        $this->assertFalse($this->hasIndustryRelationship($resolver->resolveForProposal($proposal->fresh())));

        $proposal->status = 'approved';
        $proposal->approved_at = now();
        $proposal->save();
        $this->assertFalse($this->hasIndustryRelationship($resolver->resolveForProposal($proposal->fresh())));

        $this->recordReferral($proposal, $departmentHead);
        $this->assertTrue($this->hasIndustryRelationship($resolver->resolveForProposal($proposal->fresh())));

        $liaison->managedAcademicGroups()->detach($group->id);
        $this->assertFalse($this->hasIndustryRelationship($resolver->resolveForProposal($proposal->fresh())));

        $liaison->managedAcademicGroups()->sync([$group->id]);
        $group->is_active = false;
        $group->save();
        $this->assertFalse($this->hasIndustryRelationship($resolver->resolveForProposal($proposal->fresh())));
    }

    public function test_student_department_head_relationship_requires_canonical_student_proposal_and_manager_groups_to_match(): void
    {
        $proposalGroup = $this->createGroup('Frozen proposal group');
        $currentStudentGroup = $this->createGroup('Current student group');
        $student = $this->createUser(['student'], $currentStudentGroup);
        $supervisor = $this->createUser(['supervisor'], $proposalGroup);
        $departmentHead = $this->createUser(['department_head'], $proposalGroup);
        $proposal = $this->createProposal($student, $supervisor, $proposalGroup);
        $resolver = app(RelationshipResolver::class);

        $this->assertTrue($this->hasType($resolver->resolveForProposal($proposal), 'student_supervisor'));
        $this->assertFalse($this->hasType($resolver->resolveForProposal($proposal), 'student_department_head'));

        $student->academic_group_id = $proposalGroup->id;
        $student->academic_group = $proposalGroup->name;
        $student->save();
        $this->assertTrue($this->hasType($resolver->resolveForProposal($proposal->fresh()), 'student_department_head'));

        $departmentHead->academic_group_id = $currentStudentGroup->id;
        $departmentHead->academic_group = $currentStudentGroup->name;
        $departmentHead->save();
        $this->assertFalse($this->hasType($resolver->resolveForProposal($proposal->fresh()), 'student_department_head'));
    }

    public function test_supervisor_department_head_relationship_is_limited_to_review_workflow_statuses(): void
    {
        $group = $this->createGroup('Review-stage group');
        $student = $this->createUser(['student'], $group);
        $supervisor = $this->createUser(['supervisor'], $group);
        $departmentHead = $this->createUser(['department_head'], $group);
        $proposal = $this->createProposal($student, $supervisor, $group, 'supervisor_approved');
        $resolver = app(RelationshipResolver::class);

        $this->assertTrue($this->hasType($resolver->resolveForProposal($proposal->fresh()), 'supervisor_department_head'));

        $proposal->status = 'revision_requested';
        $proposal->save();
        $this->assertFalse($this->hasType($resolver->resolveForProposal($proposal->fresh()), 'supervisor_department_head'));
    }

    public function test_lifecycle_closes_old_episode_and_creates_a_new_episode_without_reopening_history(): void
    {
        $group = $this->createGroup('Episode lifecycle group');
        $student = $this->createUser(['student'], $group);
        $supervisor = $this->createUser(['supervisor'], $group);
        $proposal = $this->createProposal($student, $supervisor, $group);
        $lifecycle = app(RelationshipLifecycleService::class);

        $firstOpen = $lifecycle->reconcileProposal($proposal);
        $first = $firstOpen->firstWhere('relationship_type', 'student_supervisor');
        $this->assertNotNull($first);
        $this->assertSame(1, (int) $first->episode_number);
        $this->assertNull($first->ended_at);

        $proposal->supervisor_id = null;
        $proposal->save();
        $this->assertCount(0, $lifecycle->reconcileProposal($proposal->id)->where('relationship_type', 'student_supervisor'));
        $closed = $first->fresh();
        $this->assertNotNull($closed->ended_at);
        $this->assertSame('relationship_no_longer_valid', $closed->end_reason);

        $proposal->supervisor_id = $supervisor->id;
        $proposal->save();
        $second = $lifecycle->reconcileProposal($proposal->id)->firstWhere('relationship_type', 'student_supervisor');
        $this->assertNotNull($second);
        $this->assertNotSame($closed->id, $second->id);
        $this->assertNotSame($closed->public_id, $second->public_id);
        $this->assertSame(2, (int) $second->episode_number);
        $this->assertNotNull($closed->fresh()->ended_at);
        $this->assertSame(2, RelationshipInstance::query()
            ->where('source_key', $closed->source_key)
            ->count());
    }

    public function test_administrative_terminal_event_ends_only_allowed_industry_relationships_and_later_open_status_starts_a_new_episode(): void
    {
        $group = $this->createGroup('Administrative relationship group');
        $student = $this->createUser(['student'], $group);
        $supervisor = $this->createUser(['supervisor'], $group);
        $departmentHead = $this->createUser(['department_head'], $group);
        $liaison = $this->createUser(['industry_liaison']);
        $liaison->managedAcademicGroups()->sync([$group->id]);
        $proposal = $this->createProposal($student, $supervisor, $group, 'approved');
        $this->recordReferral($proposal, $departmentHead);
        $lifecycle = app(RelationshipLifecycleService::class);

        $first = $lifecycle->reconcileProposal($proposal->id)
            ->firstWhere('relationship_type', 'industry_liaison_supervisor');
        $this->assertNotNull($first);

        $proposal->industryEvents()->create([
            'actor_id' => $liaison->id,
            'actor_name' => $liaison->name,
            'actor_role' => 'industry_liaison',
            'event_type' => 'final_result',
            'title' => 'Administrative follow-up result',
            'occurred_at' => now(),
            'outcome' => 'Closed administrative follow-up',
            'result_status' => 'successful',
        ]);
        $lifecycle->reconcileProposal($proposal->id);
        $closed = $first->fresh();
        $this->assertNotNull($closed->ended_at);
        $this->assertSame('final_result_recorded', $closed->end_reason);

        $proposal->industryEvents()->create([
            'actor_id' => $liaison->id,
            'actor_name' => $liaison->name,
            'actor_role' => 'industry_liaison',
            'event_type' => 'status',
            'title' => 'Administrative follow-up resumed',
            'occurred_at' => now()->addMinute(),
            'administrative_status' => 'in_progress',
        ]);
        $second = $lifecycle->reconcileProposal($proposal->id)
            ->firstWhere('relationship_type', 'industry_liaison_supervisor');

        $this->assertNotNull($second);
        $this->assertNotSame($closed->id, $second->id);
        $this->assertSame(2, (int) $second->episode_number);
        $this->assertTrue($second->isOpen());
        $this->assertDatabaseCount('proposal_industry_events', 3);
        $this->assertNotNull($closed->fresh()->ended_at);
    }

    public function test_closed_relationship_instances_cannot_be_rewritten_or_deleted(): void
    {
        $group = $this->createGroup('Immutable relationship group');
        $student = $this->createUser(['student'], $group);
        $supervisor = $this->createUser(['supervisor'], $group);
        $proposal = $this->createProposal($student, $supervisor, $group);
        $lifecycle = app(RelationshipLifecycleService::class);
        $instance = $lifecycle->reconcileProposal($proposal)->firstWhere('relationship_type', 'student_supervisor');
        $proposal->supervisor_id = null;
        $proposal->save();
        $lifecycle->reconcileProposal($proposal->id);
        $closed = $instance->fresh();

        try {
            $closed->end_reason = 'rewritten_history';
            $closed->save();
            $this->fail('A closed relationship instance must be immutable.');
        } catch (LogicException) {
            $this->assertNotNull($closed->fresh()->ended_at);
        }

        try {
            $closed->delete();
            $this->fail('A relationship instance must not be deleted.');
        } catch (LogicException) {
            $this->assertSame(1, RelationshipInstance::query()->whereKey($closed->id)->count());
        }
    }

    public function test_inactive_account_blocks_access_without_ending_or_deleting_relationship_history(): void
    {
        $group = $this->createGroup('Inactive account group');
        $student = $this->createUser(['student'], $group);
        $supervisor = $this->createUser(['supervisor'], $group);
        $proposal = $this->createProposal($student, $supervisor, $group);
        $lifecycle = app(RelationshipLifecycleService::class);
        $instance = $lifecycle->reconcileProposal($proposal)->firstWhere('relationship_type', 'student_supervisor');
        $this->assertNotNull($instance);

        $student->is_active = false;
        $student->save();
        $this->assertCount(1, $lifecycle->reconcileProposal($proposal->id)->where('relationship_type', 'student_supervisor'));
        $this->assertNull($instance->fresh()->ended_at);
        $this->assertFalse($instance->allowsHistoryAccessFor($student->fresh()));
        $this->assertFalse($instance->allowsSendingFor($student->fresh()));

        $student->is_active = true;
        $student->save();
        $proposal->supervisor_id = null;
        $proposal->save();
        $lifecycle->reconcileProposal($proposal->id);
        $closed = $instance->fresh();

        $this->assertTrue($closed->allowsHistoryAccessFor($student->fresh()));
        $this->assertFalse($closed->allowsSendingFor($student->fresh()));
        $this->assertTrue($closed->allowsHistoryAccessFor($supervisor->fresh()));
        $this->assertSame(1, RelationshipInstance::query()->where('proposal_id', $proposal->id)->count());
    }

    public function test_resolver_never_creates_liaison_to_student_or_admin_automatic_relationships(): void
    {
        $group = $this->createGroup('Forbidden pair group');
        $student = $this->createUser(['student'], $group);
        $supervisor = $this->createUser(['supervisor'], $group);
        $departmentHead = $this->createUser(['department_head'], $group);
        $liaison = $this->createUser(['industry_liaison']);
        $liaison->managedAcademicGroups()->sync([$group->id]);
        $admin = $this->createUser(['admin']);
        $proposal = $this->createProposal($student, $supervisor, $group, 'approved');
        $this->recordReferral($proposal, $departmentHead);
        $resolved = app(RelationshipResolver::class)->resolveForProposal($proposal->fresh());

        $this->assertFalse($this->hasType($resolved, 'industry_liaison_student'));
        $this->assertFalse(collect($resolved)->contains(fn (array $relation): bool => in_array(
            $admin->id,
            [$relation['participant_low_id'], $relation['participant_high_id']],
            true,
        )));

        $this->expectException(LogicException::class);
        RelationshipInstance::query()->create([
            'relationship_type' => 'industry_liaison_student',
            'participant_low_id' => min($student->id, $liaison->id),
            'participant_high_id' => max($student->id, $liaison->id),
            'proposal_id' => $proposal->id,
            'source_key' => str_repeat('a', 64),
            'episode_number' => 1,
            'started_at' => now(),
        ]);
    }

    private function createGroup(string $name): AcademicGroup
    {
        return AcademicGroup::query()->create(['name' => $name, 'is_active' => true]);
    }

    private function createUser(array $roles, ?AcademicGroup $group = null, ?string $legacyPrimaryRole = null): User
    {
        static $sequence = 0;
        $sequence++;
        $roleNames = array_values(array_unique($roles));

        return User::query()->create([
            'name' => 'Relationship Test User '.$sequence,
            'email' => 'relationship-test-'.$sequence.'@example.test',
            'password' => Hash::make('test-only-password'),
            'role' => $legacyPrimaryRole ?? ($roleNames[0] ?? 'student'),
            'roles' => $roleNames,
            'academic_group' => $group?->name,
            'academic_group_id' => $group?->id,
            'is_active' => true,
        ]);
    }

    private function createProposal(
        User $student,
        ?User $supervisor,
        ?AcademicGroup $group,
        string $status = 'draft',
    ): Proposal {
        return Proposal::query()->create([
            'student_id' => $student->id,
            'supervisor_id' => $supervisor?->id,
            'academic_group_id' => $group?->id,
            'title' => 'Relationship lifecycle proposal',
            'project_description' => 'A test project description.',
            'methodology' => 'A test method.',
            'status' => $status,
            'approved_at' => $status === 'approved' ? now() : null,
        ]);
    }

    private function recordReferral(Proposal $proposal, User $actor): void
    {
        $proposal->industryEvents()->create([
            'actor_id' => $actor->id,
            'actor_name' => $actor->name,
            'actor_role' => 'department_head',
            'event_type' => 'referral',
            'title' => 'Administrative referral',
            'description' => 'Test referral event.',
            'occurred_at' => now(),
            'administrative_status' => 'referred',
        ]);
    }

    private function hasIndustryRelationship(array $relationships): bool
    {
        foreach ($relationships as $relationship) {
            if (str_starts_with($relationship['relationship_type'], 'industry_liaison_')) {
                return true;
            }
        }

        return false;
    }

    private function hasType(array $relationships, string $type): bool
    {
        foreach ($relationships as $relationship) {
            if ($relationship['relationship_type'] === $type) {
                return true;
            }
        }

        return false;
    }
}
