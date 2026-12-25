<?php

namespace Tests\Feature;

use App\Models\AcademicGroup;
use App\Models\Conversation;
use App\Models\Proposal;
use App\Models\RelationshipInstance;
use App\Models\User;
use App\Services\Messaging\RelationshipLifecycleService;
use App\Services\Messaging\RelationshipResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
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

    public function test_proposal_submission_creates_its_relationship_episode_once_even_on_idempotent_retry(): void
    {
        $group = $this->createGroup('Submitted proposal lifecycle group');
        $student = $this->createUser(['student'], $group);
        \App\Models\StudentProfile::query()->create([
            'user_id' => $student->id,
            'student_id' => 'REL-'.$student->id,
            'academic_group' => $group->name,
            'academic_group_id' => $group->id,
            'semester_of_entry' => '1403-1',
            'field_of_study' => 'Software Engineering',
            'specialization' => 'Software',
            'degree_level' => 'bachelor',
            'education_system' => 'day',
            'admission_year' => 1403,
            'postal_address' => 'Test address',
            'landline' => '02112345678',
            'mobile' => '09121234567',
        ]);
        $supervisor = $this->createUser(['supervisor'], $group);
        Sanctum::actingAs($student);
        $payload = [
            'supervisor_id' => $supervisor->id,
            'academic_semester' => 2,
            'academic_year' => 1405,
            'title' => 'Lifecycle submission proposal',
            'short_description' => 'Proposal summary.',
            'objectives' => 'Proposal objectives.',
            'project_description' => implode("\n", [
                str_repeat('Project background and problem statement. ', 3),
                str_repeat('Scope and intended implementation. ', 3),
                str_repeat('Methods and resources. ', 3),
                str_repeat('Expected outcome and beneficiaries. ', 3),
            ]),
            'methodology' => 'A documented test method.',
            'start_date' => '2027-01-10',
            'expected_end_date' => '2027-06-10',
            'keywords' => ['messaging', 'lifecycle', 'proposal'],
        ];
        $key = '0c7074cf-1fe1-4e0c-91ef-605775651381';

        $first = $this->withHeader('Idempotency-Key', $key)
            ->postJson('/api/proposals', $payload)
            ->assertCreated();
        $proposalId = $first->json('proposal.id');
        $this->assertDatabaseHas('relationship_instances', [
            'proposal_id' => $proposalId,
            'relationship_type' => 'student_supervisor',
            'ended_at' => null,
        ]);

        $this->withHeader('Idempotency-Key', $key)
            ->postJson('/api/proposals', $payload)
            ->assertOk()
            ->assertJsonPath('proposal.id', $proposalId);
        $this->assertSame(1, RelationshipInstance::query()
            ->where('proposal_id', $proposalId)
            ->where('relationship_type', 'student_supervisor')
            ->count());
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('conversation_members', 2);
    }

    public function test_terminal_industry_event_closes_episode_in_request_and_later_open_status_starts_a_new_one(): void
    {
        $group = $this->createGroup('Transactional event group');
        $student = $this->createUser(['student'], $group);
        $supervisor = $this->createUser(['supervisor'], $group);
        $departmentHead = $this->createUser(['department_head'], $group);
        $liaison = $this->createUser(['industry_liaison']);
        $liaison->managedAcademicGroups()->sync([$group->id]);
        $proposal = $this->createProposal($student, $supervisor, $group, 'approved');
        $this->recordReferral($proposal, $departmentHead);
        $first = app(RelationshipLifecycleService::class)->reconcileProposal($proposal)
            ->firstWhere('relationship_type', 'industry_liaison_supervisor');
        $this->assertNotNull($first);
        $firstConversation = $first->conversation()->firstOrFail();

        Sanctum::actingAs($liaison);
        $this->postJson("/api/industry-liaison/proposals/{$proposal->id}/tracking-events", [
            'event_type' => 'final_result',
            'result_status' => 'successful',
            'outcome' => 'Administrative follow-up completed.',
            'occurred_at' => now()->toDateTimeString(),
        ])->assertCreated();

        $closed = $first->fresh();
        $this->assertNotNull($closed->ended_at);
        $this->assertSame('final_result_recorded', $closed->end_reason);

        $this->postJson("/api/industry-liaison/proposals/{$proposal->id}/tracking-events", [
            'event_type' => 'status',
            'administrative_status' => 'in_progress',
            'occurred_at' => now()->addMinute()->toDateTimeString(),
        ])->assertCreated();

        $second = RelationshipInstance::query()
            ->where('source_key', $closed->source_key)
            ->whereNull('ended_at')
            ->first();
        $this->assertNotNull($second);
        $this->assertSame(2, (int) $second->episode_number);
        $this->assertNotSame($closed->id, $second->id);
        $secondConversation = $second->conversation()->firstOrFail();
        $this->assertNotSame($firstConversation->id, $secondConversation->id);
        $this->assertSame(2, Conversation::query()->whereIn('relationship_instance_id', [$closed->id, $second->id])->count());
        $this->assertNotNull($closed->fresh()->ended_at);
        $this->assertSame(3, $proposal->industryEvents()->count());

        $this->postJson("/api/industry-liaison/proposals/{$proposal->id}/tracking-events", [
            'event_type' => 'status',
            'administrative_status' => 'completed',
            'occurred_at' => now()->addMinutes(2)->toDateTimeString(),
        ])->assertCreated();
        $this->assertNotNull($second->fresh()->ended_at);
        $this->assertSame('administrative_tracking_completed', $second->fresh()->end_reason);

        $this->postJson("/api/industry-liaison/proposals/{$proposal->id}/tracking-events", [
            'event_type' => 'status',
            'administrative_status' => 'awaiting_response',
            'occurred_at' => now()->addMinutes(3)->toDateTimeString(),
        ])->assertCreated();
        $third = RelationshipInstance::query()
            ->where('source_key', $second->source_key)
            ->whereNull('ended_at')
            ->first();
        $this->assertNotNull($third);
        $this->assertSame(3, (int) $third->episode_number);
        $this->assertSame(5, $proposal->industryEvents()->count());
    }

    public function test_same_account_pair_has_independent_episodes_per_proposal(): void
    {
        $group = $this->createGroup('Multiple proposal source group');
        $student = $this->createUser(['student'], $group);
        $supervisor = $this->createUser(['supervisor'], $group);
        $firstProposal = $this->createProposal($student, $supervisor, $group);
        $secondProposal = $this->createProposal($student, $supervisor, $group);
        $lifecycle = app(RelationshipLifecycleService::class);

        $open = $lifecycle->reconcileProposals([$firstProposal->id, $secondProposal->id])
            ->where('relationship_type', 'student_supervisor')
            ->values();
        $this->assertCount(2, $open);
        $this->assertNotSame($open[0]->source_key, $open[1]->source_key);
        $this->assertNotSame($open[0]->proposal_id, $open[1]->proposal_id);

        $firstProposal->supervisor_id = null;
        $firstProposal->save();
        $lifecycle->reconcileProposal($firstProposal);

        $firstRelation = $open->firstWhere('proposal_id', $firstProposal->id);
        $secondRelation = $open->firstWhere('proposal_id', $secondProposal->id);
        $this->assertNotNull($firstRelation->fresh()->ended_at);
        $this->assertNull($secondRelation->fresh()->ended_at);
        $remaining = RelationshipInstance::query()
            ->where('proposal_id', $secondProposal->id)
            ->where('relationship_type', 'student_supervisor')
            ->whereNull('ended_at')
            ->first();
        $this->assertNotNull($remaining, 'Changing one Proposal must not close the independent relationship from another.');
    }

    public function test_supervisor_and_department_review_status_changes_reconcile_inside_their_transactions(): void
    {
        $group = $this->createGroup('Review lifecycle group');
        $student = $this->createUser(['student'], $group);
        $supervisor = $this->createUser(['supervisor'], $group);
        $departmentHead = $this->createUser(['department_head'], $group);
        $proposal = $this->createProposal($student, $supervisor, $group, 'supervisor_review');
        $lifecycle = app(RelationshipLifecycleService::class);
        $lifecycle->reconcileProposal($proposal);
        $this->assertFalse($this->hasType(
            app(RelationshipResolver::class)->resolveForProposal($proposal->fresh()),
            'supervisor_department_head',
        ));

        Sanctum::actingAs($supervisor);
        $this->postJson("/api/proposals/{$proposal->id}/supervisor-review", [
            'decision' => 'approved',
            'comments' => null,
        ])->assertOk();
        $relation = RelationshipInstance::query()
            ->where('proposal_id', $proposal->id)
            ->where('relationship_type', 'supervisor_department_head')
            ->whereNull('ended_at')
            ->first();
        $this->assertNotNull($relation);

        Sanctum::actingAs($departmentHead);
        $this->postJson("/api/proposals/{$proposal->id}/department-review", [
            'decision' => 'revision_requested',
            'comments' => 'Return for revision.',
        ])->assertOk();

        $this->assertNotNull($relation->fresh()->ended_at);
        $this->assertSame('proposal_status_changed', $relation->fresh()->end_reason);
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id, 'status' => 'revision_requested']);
    }

    public function test_student_group_change_reconciles_all_of_the_students_proposals_transactionally(): void
    {
        $oldGroup = $this->createGroup('Student old group');
        $newGroup = $this->createGroup('Student new group');
        $student = $this->createUser(['student'], $oldGroup);
        $supervisor = $this->createUser(['supervisor'], $oldGroup);
        $departmentHead = $this->createUser(['department_head'], $oldGroup);
        $proposal = $this->createProposal($student, $supervisor, $oldGroup);
        $secondProposal = $this->createProposal($student, $supervisor, $oldGroup);
        $open = app(RelationshipLifecycleService::class)->reconcileProposals([$proposal->id, $secondProposal->id]);
        $studentHeads = $open->where('relationship_type', 'student_department_head')->values();
        $studentSupervisors = $open->where('relationship_type', 'student_supervisor')->values();
        $this->assertCount(2, $studentHeads);
        $this->assertCount(2, $studentSupervisors);

        Sanctum::actingAs($student);
        $this->putJson('/api/student-profile', ['academic_group' => $newGroup->name])->assertOk();

        foreach ($studentHeads as $studentHead) {
            $this->assertNotNull($studentHead->fresh()->ended_at);
            $this->assertDatabaseHas('relationship_instances', [
                'id' => $studentHead->id,
                'end_reason' => 'relationship_no_longer_valid',
            ]);
        }
        foreach ($studentSupervisors as $studentSupervisor) {
            $this->assertNull($studentSupervisor->fresh()->ended_at);
        }
    }

    public function test_staff_role_change_reconciles_role_dependent_episodes(): void
    {
        $group = $this->createGroup('Staff role group');
        $student = $this->createUser(['student'], $group);
        $supervisor = $this->createUser(['supervisor'], $group);
        $departmentHead = $this->createUser(['department_head'], $group);
        $liaison = $this->createUser(['industry_liaison']);
        $liaison->managedAcademicGroups()->sync([$group->id]);
        $proposal = $this->createProposal($student, $supervisor, $group, 'supervisor_approved');
        $secondProposal = $this->createProposal($student, $supervisor, $group, 'supervisor_approved');
        $relations = app(RelationshipLifecycleService::class)
            ->reconcileProposals([$proposal->id, $secondProposal->id])
            ->where('relationship_type', 'supervisor_department_head')
            ->values();
        $this->assertCount(2, $relations);

        Sanctum::actingAs($liaison);
        $this->putJson("/api/academic-staff/{$departmentHead->id}", [
            'email' => $departmentHead->email,
            'roles' => ['supervisor'],
        ])->assertOk();

        foreach ($relations as $relation) {
            $this->assertNotNull($relation->fresh()->ended_at);
            $this->assertSame('role_removed', $relation->fresh()->end_reason);
        }
        $this->assertTrue($departmentHead->fresh()->hasRole('supervisor'));
        $this->assertFalse($departmentHead->fresh()->hasRole('department_head'));
    }

    public function test_admin_staff_group_change_reconciles_proposals_in_both_old_and_new_groups(): void
    {
        $oldGroup = $this->createGroup('Admin-managed staff old group');
        $newGroup = $this->createGroup('Admin-managed staff new group');
        $student = $this->createUser(['student'], $oldGroup);
        $departmentHead = $this->createUser(['department_head'], $oldGroup);
        $proposal = $this->createProposal($student, null, $oldGroup);
        $relation = app(RelationshipLifecycleService::class)->reconcileProposal($proposal)
            ->firstWhere('relationship_type', 'student_department_head');
        $this->assertNotNull($relation);
        $admin = $this->createUser(['admin']);
        Sanctum::actingAs($admin);

        $this->putJson("/api/admin/users/{$departmentHead->id}", [
            'name' => $departmentHead->name,
            'email' => $departmentHead->email,
            'roles' => ['department_head'],
            'academic_group' => $newGroup->name,
            'managed_group_ids' => [],
            'is_active' => true,
        ])->assertOk();

        $this->assertNotNull($relation->fresh()->ended_at);
        $this->assertSame('relationship_no_longer_valid', $relation->fresh()->end_reason);
        $this->assertDatabaseHas('relationship_instances', ['id' => $relation->id]);
    }

    public function test_liaison_group_assignment_change_reconciles_every_proposal_in_old_and_new_scopes(): void
    {
        $oldGroup = $this->createGroup('Liaison old scope');
        $newGroup = $this->createGroup('Liaison new scope');
        $student = $this->createUser(['student'], $oldGroup);
        $supervisor = $this->createUser(['supervisor'], $oldGroup);
        $departmentHead = $this->createUser(['department_head'], $oldGroup);
        $liaison = $this->createUser(['industry_liaison']);
        $liaison->managedAcademicGroups()->sync([$oldGroup->id, $newGroup->id]);
        $proposal = $this->createProposal($student, $supervisor, $oldGroup, 'approved');
        $secondProposal = $this->createProposal($student, $supervisor, $oldGroup, 'approved');
        $this->recordReferral($proposal, $departmentHead);
        $this->recordReferral($secondProposal, $departmentHead);
        $relations = app(RelationshipLifecycleService::class)
            ->reconcileProposals([$proposal->id, $secondProposal->id])
            ->where('relationship_type', 'industry_liaison_supervisor')
            ->values();
        $this->assertCount(2, $relations);

        Sanctum::actingAs($liaison);
        $this->putJson('/api/industry-liaison/academic-groups', [
            'group_ids' => [$newGroup->id],
        ])->assertOk();

        foreach ($relations as $relation) {
            $this->assertNotNull($relation->fresh()->ended_at);
            $this->assertSame('liaison_scope_changed', $relation->fresh()->end_reason);
        }
        $this->assertDatabaseHas('proposal_industry_events', [
            'proposal_id' => $proposal->id,
            'event_type' => 'referral',
        ]);
    }

    public function test_account_deactivation_reconciles_without_ending_or_deleting_relationship_history(): void
    {
        $group = $this->createGroup('Inactive account lifecycle group');
        $student = $this->createUser(['student'], $group);
        $supervisor = $this->createUser(['supervisor'], $group);
        $liaison = $this->createUser(['industry_liaison']);
        $liaison->managedAcademicGroups()->sync([$group->id]);
        $proposal = $this->createProposal($student, $supervisor, $group);
        $relation = app(RelationshipLifecycleService::class)->reconcileProposal($proposal)
            ->firstWhere('relationship_type', 'student_supervisor');
        $this->assertNotNull($relation);

        Sanctum::actingAs($liaison);
        $this->patchJson("/api/academic-staff/{$supervisor->id}/status", [
            'is_active' => false,
        ])->assertOk();

        $inactiveSupervisor = $supervisor->fresh();
        $this->assertNull($relation->fresh()->ended_at);
        $this->assertFalse($relation->fresh()->allowsHistoryAccessFor($inactiveSupervisor));
        $this->assertFalse($relation->fresh()->allowsSendingFor($inactiveSupervisor));
        $this->assertSame(1, RelationshipInstance::query()->where('proposal_id', $proposal->id)->count());
    }

    public function test_admin_account_deactivation_is_a_messaging_access_gate_not_a_history_transition(): void
    {
        $group = $this->createGroup('Admin account status group');
        $student = $this->createUser(['student'], $group);
        $supervisor = $this->createUser(['supervisor'], $group);
        $proposal = $this->createProposal($student, $supervisor, $group);
        $relation = app(RelationshipLifecycleService::class)->reconcileProposal($proposal)
            ->firstWhere('relationship_type', 'student_supervisor');
        $admin = $this->createUser(['admin']);
        Sanctum::actingAs($admin);

        $this->putJson("/api/admin/users/{$supervisor->id}", [
            'name' => $supervisor->name,
            'email' => $supervisor->email,
            'roles' => ['supervisor'],
            'academic_group' => $group->name,
            'is_active' => false,
        ])->assertOk();

        $inactive = $supervisor->fresh();
        $this->assertNull($relation->fresh()->ended_at);
        $this->assertFalse($relation->fresh()->allowsHistoryAccessFor($inactive));
        $this->assertFalse($relation->fresh()->allowsSendingFor($inactive));
    }

    public function test_group_deactivation_closes_group_relationships_but_preserves_proposal_assignment_relationship(): void
    {
        $this->createGroup('Reserved canonical group fixture');
        $group = $this->createGroup('Group deactivation lifecycle');
        $student = $this->createUser(['student'], $group);
        $supervisor = $this->createUser(['supervisor'], $group);
        $departmentHead = $this->createUser(['department_head'], $group);
        $proposal = $this->createProposal($student, $supervisor, $group, 'supervisor_approved');
        $open = app(RelationshipLifecycleService::class)->reconcileProposal($proposal);
        $studentSupervisor = $open->firstWhere('relationship_type', 'student_supervisor');
        $supervisorHead = $open->firstWhere('relationship_type', 'supervisor_department_head');
        $studentHead = $open->firstWhere('relationship_type', 'student_department_head');
        $admin = $this->createUser(['admin']);
        Sanctum::actingAs($admin);

        $this->putJson("/api/admin/groups/{$group->id}", [
            'name' => $group->name,
            'is_active' => false,
        ])->assertOk();

        $this->assertNull($studentSupervisor->fresh()->ended_at);
        $this->assertNotNull($supervisorHead->fresh()->ended_at);
        $this->assertNotNull($studentHead->fresh()->ended_at);
        $this->assertSame('group_deactivated', $supervisorHead->fresh()->end_reason);
        $this->assertFalse($group->fresh()->is_active);
    }

    public function test_proposal_and_account_hard_deletion_are_blocked_or_converted_when_relationship_history_exists(): void
    {
        $group = $this->createGroup('Permanent relationship history group');
        $student = $this->createUser(['student'], $group);
        $departmentHead = $this->createUser(['department_head'], $group);
        $proposal = $this->createProposal($student, null, $group);
        $relation = app(RelationshipLifecycleService::class)->reconcileProposal($proposal)
            ->firstWhere('relationship_type', 'student_department_head');
        $this->assertNotNull($relation);

        Sanctum::actingAs($student);
        $this->deleteJson("/api/proposals/{$proposal->id}")->assertStatus(409);
        try {
            $proposal->delete();
            $this->fail('A proposal with relationship history must not be hard-deleted.');
        } catch (LogicException) {
            $this->assertDatabaseHas('proposals', ['id' => $proposal->id]);
        }

        $admin = $this->createUser(['admin']);
        Sanctum::actingAs($admin);
        $this->postJson('/api/admin/reset/proposals', [
            'confirmation' => 'RESET NON-REJECTED PROPOSALS',
        ])->assertOk();
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id]);
        $this->deleteJson("/api/admin/users/{$student->id}")
            ->assertOk()
            ->assertJsonPath('mode', 'deactivated');

        $this->assertFalse($student->fresh()->is_active);
        $this->assertNull($relation->fresh()->ended_at);
        $this->assertSame(1, RelationshipInstance::query()->where('participant_low_id', $student->id)
            ->orWhere('participant_high_id', $student->id)
            ->count());
        $this->assertNotNull($departmentHead->fresh());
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
