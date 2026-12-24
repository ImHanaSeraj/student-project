<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicGroup;
use App\Models\Proposal;
use App\Models\ProposalApproval;
use App\Models\User;
use App\Services\Messaging\RelationshipLifecycleService;
use App\Support\ActivityLogger;
use App\Support\InternalNotificationWriter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProposalReviewController extends Controller
{
    /**
     * Display proposals assigned to the authenticated supervisor.
     */
    public function supervisorIndex(Request $request)
    {
        $supervisor = $request->user();

        if (!$supervisor->hasRole('supervisor')) {
            return response()->json([
                'success' => false,
                'message' => 'فقط استاد راهنما به این بخش دسترسی دارد.',
            ], 403);
        }

        $proposals = Proposal::with([
            'student:id,name,email',
            'student.studentProfile:id,user_id,student_id,academic_group,academic_group_id,field_of_study,specialization',
            'academicGroup',
            'keywords',
            'files:id,proposal_id,original_name,mime_type,file_size,file_type,created_at',
            'approvals.reviewer:id,name,role,roles',
        ])
            ->where('supervisor_id', $supervisor->id)
            ->whereIn('status', [
                'supervisor_review',
                'submitted',
            ])
            ->latest('created_at')
            ->latest('id')
            ->get();

        $proposalStatistics = Proposal::query()
            ->where('supervisor_id', $supervisor->id)
            ->selectRaw(
                'COUNT(*) as total, '
                . 'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as in_review, '
                . 'SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) as approved, '
                . 'SUM(CASE WHEN status = ? AND revision_stage = ? THEN 1 ELSE 0 END) as revision_requests, '
                . 'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as rejected',
                ['supervisor_review', 'supervisor_approved', 'approved', 'revision_requested', 'supervisor', 'rejected']
            )
            ->first();

        $students = User::query()
            ->where('is_active', true)
            ->whereHas('submittedProposals', function ($query) use ($supervisor) {
                $query->where('supervisor_id', $supervisor->id);
            })
            ->withCount(['submittedProposals as supervised_proposals_count' => function ($query) use ($supervisor) {
                $query->where('supervisor_id', $supervisor->id);
            }])
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        $recentActivity = Proposal::with('student:id,name')
            ->where('supervisor_id', $supervisor->id)
            ->latest('updated_at')
            ->latest('id')
            ->limit(5)
            ->get(['id', 'student_id', 'title', 'status', 'revision_stage', 'submitted_at', 'updated_at']);

        $reviewHistory = ProposalApproval::with([
            'proposal:id,title,student_id,status',
            'proposal.student:id,name',
        ])
            ->where('reviewer_id', $supervisor->id)
            ->where('stage', 'supervisor')
            ->latest('reviewed_at')
            ->latest('id')
            ->get();

        $revisionRequests = Proposal::with([
            'student:id,name,email',
            'student.studentProfile:id,user_id,student_id,academic_group,academic_group_id,field_of_study,specialization',
            'academicGroup',
            'keywords',
            'files:id,proposal_id,original_name,mime_type,file_size,file_type,created_at',
            'approvals.reviewer:id,name,role,roles',
        ])
            ->where('supervisor_id', $supervisor->id)
            ->where('status', 'revision_requested')
            ->where('revision_stage', 'supervisor')
            ->latest('updated_at')
            ->get();

        return response()->json([
            'success' => true,
            'proposals' => $proposals,
            'statistics' => [
                'total' => (int) ($proposalStatistics->total ?? 0),
                'inReview' => (int) ($proposalStatistics->in_review ?? 0),
                'approved' => (int) ($proposalStatistics->approved ?? 0),
                'revisionRequests' => (int) ($proposalStatistics->revision_requests ?? 0),
                'rejected' => (int) ($proposalStatistics->rejected ?? 0),
                'activeStudents' => $students->count(),
            ],
            'students' => $students,
            'activity' => $recentActivity,
            'reviewHistory' => $reviewHistory,
            'revisionRequests' => $revisionRequests,
        ]);
    }

    /**
     * Display proposals waiting for department head review.
     */
    public function departmentHeadIndex(Request $request)
    {
        $departmentHead = $request->user();

        if (!$departmentHead->hasRole('department_head')) {
            return response()->json([
                'success' => false,
                'message' => 'فقط مدیر گروه به این بخش دسترسی دارد.',
            ], 403);
        }

        $academicGroup = $departmentHead->academicGroup
            ?: AcademicGroup::query()->where('name', $departmentHead->academic_group)->first();

        if (!$academicGroup) {
            return response()->json([
                'success' => false,
                'message' => 'گروه آموزشی معتبر برای حساب مدیر گروه ثبت نشده است.',
            ], 422);
        }

        $academicGroupId = $academicGroup->id;

        $proposals = $this->whereStudentAcademicGroup(
            Proposal::with([
                'student:id,name',
                'student.studentProfile:id,user_id,student_id,field_of_study,specialization,degree_level,education_system,admission_year,completed_credits',
                'academicGroup',
                'supervisor:id,name,email,academic_group_id',
                'keywords',
                'files:id,proposal_id,original_name,mime_type,file_size,file_type,created_at',
                'approvals.reviewer:id,name,role,roles',
            ])->whereIn('status', [
                'supervisor_approved',
                'department_review',
            ]),
            $academicGroupId,
        )->latest('created_at')->latest('id')->get();

        $reviewHistory = ProposalApproval::with([
            'reviewer:id,name,role,roles',
            'proposal:id,title,student_id,status,supervisor_id',
            'proposal.student:id,name',
        ])
            ->whereIn('stage', ['supervisor', 'department_head'])
            ->whereHas('proposal', function (Builder $query) use ($academicGroupId): void {
                $this->whereStudentAcademicGroup($query, $academicGroupId);
            })
            ->latest('reviewed_at')
            ->latest('id')
            ->get();

        $groupStatistics = $this->whereStudentAcademicGroup(
            Proposal::query(),
            $academicGroupId,
        )->selectRaw(
            'COUNT(*) as total, '
            . 'SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) as pending, '
            . 'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as approved, '
            . 'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as rejected',
            ['supervisor_approved', 'department_review', 'approved', 'rejected']
        )->first();

        $recentActivity = $this->whereStudentAcademicGroup(
            Proposal::with('student:id,name'),
            $academicGroupId,
        )->latest('updated_at')
            ->latest('id')
            ->limit(3)
            ->get(['id', 'student_id', 'title', 'status', 'updated_at']);

        return response()->json([
            'success' => true,
            'academic_group' => $academicGroup->name,
            'academic_group_id' => $academicGroup->id,
            'proposals' => $proposals,
            'reviewHistory' => $reviewHistory,
            'statistics' => [
                'total' => (int) ($groupStatistics->total ?? 0),
                'pending' => (int) ($groupStatistics->pending ?? 0),
                'approved' => (int) ($groupStatistics->approved ?? 0),
                'rejected' => (int) ($groupStatistics->rejected ?? 0),
            ],
            'activity' => $recentActivity,
        ]);
    }

    /**
     * Supervisor reviews a submitted or resubmitted proposal.
     */
    public function reviewBySupervisor(Request $request, $id)
    {
        $supervisor = $request->user();

        if (!$supervisor->hasRole('supervisor')) {
            return response()->json([
                'success' => false,
                'message' => 'فقط استاد راهنما اجازه بررسی پروپوزال را دارد.',
            ], 403);
        }

        $validated = $request->validate([
            'decision' => [
                'required',
                'in:approved,revision_requested,rejected',
            ],
            'comments' => [
                'nullable',
                'string',
                'max:10000',
                'required_if:decision,revision_requested,rejected',
            ],
        ], [
            'decision.required' => 'انتخاب نتیجه بررسی الزامی است.',
            'decision.in' => 'نتیجه بررسی معتبر نیست.',
            'comments.required_if' => 'برای رد یا درخواست اصلاح، توضیحات الزامی است.',
        ]);

        $proposal = DB::transaction(function () use (
            $id,
            $validated,
            $supervisor
        ) {
            $proposal = Proposal::where('id', $id)
                ->lockForUpdate()
                ->firstOrFail();

            // Only the assigned supervisor can review.
            if ((int) $proposal->supervisor_id !== (int) $supervisor->id) {
                abort(403, 'این پروپوزال به شما اختصاص داده نشده است.');
            }

            if ($proposal->status === 'rejected') {
                abort(409, 'رد نهایی ثبت شده و تصمیم این پروپوزال قابل تغییر یا بازگشایی نیست.');
            }

            // Only proposals in supervisor review can be reviewed.
            if (!in_array($proposal->status, [
                'submitted',
                'supervisor_review',
            ], true)) {
                abort(409, 'این پروپوزال در مرحله بررسی استاد راهنما نیست.');
            }

            // Save a new review history record.
            $approval = $proposal->approvals()->create([
                'reviewer_id' => $supervisor->id,
                'stage' => 'supervisor',
                'decision' => $validated['decision'],
                'comments' => $validated['comments'] ?? null,
                'reviewed_at' => now(),
            ]);

            if ($validated['decision'] === 'approved') {
                $proposal->status = 'supervisor_approved';
                $proposal->revision_stage = null;
                $proposal->approved_at = null;
            } elseif ($validated['decision'] === 'revision_requested') {
                $proposal->status = 'revision_requested';
                $proposal->revision_stage = 'supervisor';
                $proposal->approved_at = null;
            } else {
                $proposal->status = 'rejected';
                $proposal->revision_stage = null;
                $proposal->approved_at = null;
            }

            $proposal->save();
            app(RelationshipLifecycleService::class)->reconcileProposal($proposal);

            $decisionLabels = ['approved' => 'تأیید شد', 'revision_requested' => 'نیازمند اصلاح شد', 'rejected' => 'رد نهایی شد'];
            $stageLabel = $validated['decision'] === 'revision_requested' ? 'درخواست اصلاح از استاد راهنما' : 'تصمیم استاد راهنما';
            InternalNotificationWriter::send(
                $proposal->student,
                'supervisor_decision',
                $stageLabel,
                "{$stageLabel}: پروپوزال «{$proposal->title}» {$decisionLabels[$validated['decision']]}.",
                $proposal,
                "proposal:{$proposal->id}:decision:supervisor:{$approval->id}",
            );
            if ($validated['decision'] === 'approved') {
                foreach (InternalNotificationWriter::departmentHeads($proposal) as $departmentHead) {
                    InternalNotificationWriter::send(
                        $departmentHead,
                        'proposal_referred_department_head',
                        'ارجاع پروپوزال به مدیر گروه',
                        "پروپوزال «{$proposal->title}» پس از تأیید استاد راهنما برای بررسی شما ارجاع شد.",
                        $proposal,
                        "proposal:{$proposal->id}:department:supervisor-approved",
                    );
                }
            }

            return $proposal;
        });

        $decisionLabels = [
            'approved' => 'تأیید',
            'revision_requested' => 'درخواست اصلاح',
            'rejected' => 'رد',
        ];
        ActivityLogger::record(
            $supervisor,
            'proposal.reviewed.supervisor',
            "{$supervisor->name} نتیجهٔ بررسی استاد را برای «{$proposal->title}» ثبت کرد: {$decisionLabels[$validated['decision']]}.",
            'proposal',
            $proposal->id,
            $proposal->title,
            ['stage' => 'supervisor', 'decision' => $validated['decision']],
        );

        return response()->json([
            'success' => true,
            'message' => 'نظر استاد راهنما با موفقیت ثبت شد.',
            'proposal' => $proposal->load([
                'keywords',
                'supervisor:id,name',
                'approvals.reviewer:id,name,role,roles',
            ]),
        ]);
    }

    /**
     * Department head reviews a supervisor-approved or resubmitted proposal.
     */
    public function reviewByDepartmentHead(Request $request, $id)
    {
        $departmentHead = $request->user();

        if (!$departmentHead->hasRole('department_head')) {
            return response()->json([
                'success' => false,
                'message' => 'فقط مدیر گروه اجازه بررسی این پروپوزال را دارد.',
            ], 403);
        }

        $academicGroup = $departmentHead->academicGroup
            ?: AcademicGroup::query()->where('name', $departmentHead->academic_group)->first();

        if (!$academicGroup) {
            return response()->json([
                'success' => false,
                'message' => 'گروه آموزشی معتبر برای حساب مدیر گروه ثبت نشده است.',
            ], 422);
        }

        $academicGroupId = $academicGroup->id;

        $validated = $request->validate([
            'decision' => [
                'required',
                'in:approved,revision_requested,rejected',
            ],
            'comments' => [
                'nullable',
                'string',
                'max:10000',
                'required_if:decision,revision_requested,rejected',
            ],
        ], [
            'decision.required' => 'انتخاب نتیجه بررسی الزامی است.',
            'decision.in' => 'نتیجه بررسی معتبر نیست.',
            'comments.required_if' => 'برای رد یا درخواست اصلاح، توضیحات الزامی است.',
        ]);

        $proposal = DB::transaction(function () use (
            $id,
            $validated,
            $departmentHead,
            $academicGroupId
        ) {
            $proposal = Proposal::with('student.studentProfile')
                ->where('id', $id)
                ->lockForUpdate()
                ->firstOrFail();

            // Verify the proposal belongs to the student's canonical group.
            $student = $proposal->student;
            $studentGroupId = $proposal->academic_group_id
                ?: ($student?->studentProfile?->academic_group_id ?: $student?->academic_group_id);

            if (!$studentGroupId || (int) $studentGroupId !== (int) $academicGroupId) {
                abort(403, 'این پروپوزال متعلق به گروه آموزشی شما نیست.');
            }

            if ($proposal->status === 'rejected') {
                abort(409, 'رد نهایی ثبت شده و تصمیم این پروپوزال قابل تغییر یا بازگشایی نیست.');
            }

            // Only supervisor-approved or department-resubmitted proposals
            // can be reviewed by the department head.
            if (!in_array($proposal->status, [
                'supervisor_approved',
                'department_review',
            ], true)) {
                abort(409, 'این پروپوزال در مرحله بررسی مدیر گروه نیست.');
            }

            // Save a new review history record.
            $approval = $proposal->approvals()->create([
                'reviewer_id' => $departmentHead->id,
                'stage' => 'department_head',
                'decision' => $validated['decision'],
                'comments' => $validated['comments'] ?? null,
                'reviewed_at' => now(),
            ]);

            if ($validated['decision'] === 'approved') {
                $proposal->status = 'approved';
                $proposal->revision_stage = null;
                $proposal->approved_at = now();
            } elseif ($validated['decision'] === 'revision_requested') {
                $proposal->status = 'revision_requested';
                $proposal->revision_stage = 'department_head';
                $proposal->approved_at = null;
            } else {
                $proposal->status = 'rejected';
                $proposal->revision_stage = null;
                $proposal->approved_at = null;
            }

            $proposal->save();

            // Final group approval is the handoff into the administrative
            // liaison workflow; it does not alter the academic decision.
            if (
                $validated['decision'] === 'approved'
                && !$proposal->industryEvents()->where('event_type', 'referral')->exists()
            ) {
                $proposal->industryEvents()->create([
                    'actor_id' => $departmentHead->id,
                    'actor_name' => $departmentHead->name,
                    'actor_role' => 'department_head',
                    'event_type' => 'referral',
                    'title' => 'ارجاع به ارتباط با صنعت',
                    'description' => 'ارجاع اداری پس از تأیید نهایی مدیر گروه ثبت شد.',
                    'occurred_at' => $proposal->approved_at,
                    'administrative_status' => 'referred',
                ]);
            }
            app(RelationshipLifecycleService::class)->reconcileProposal($proposal);

            $decisionLabels = ['approved' => 'تأیید شد', 'revision_requested' => 'نیازمند اصلاح شد', 'rejected' => 'رد نهایی شد'];
            $stageLabel = $validated['decision'] === 'revision_requested' ? 'درخواست اصلاح از مدیر گروه' : 'تصمیم مدیر گروه';
            InternalNotificationWriter::send(
                $proposal->student,
                'department_head_decision',
                $stageLabel,
                "{$stageLabel}: پروپوزال «{$proposal->title}» {$decisionLabels[$validated['decision']]}.",
                $proposal,
                "proposal:{$proposal->id}:decision:department_head:{$approval->id}",
            );
            if ($validated['decision'] === 'approved') {
                foreach (InternalNotificationWriter::industryLiaisons($proposal) as $liaison) {
                    InternalNotificationWriter::send(
                        $liaison,
                        'proposal_referred_industry_liaison',
                        'ارجاع پروپوزال به مسئول ارتباط با صنعت',
                        "پروپوزال «{$proposal->title}» پس از تأیید مدیر گروه برای پیگیری اداری ارجاع شد.",
                        $proposal,
                        "proposal:{$proposal->id}:industry:referral",
                    );
                }
            }

            return $proposal;
        });

        $decisionLabels = [
            'approved' => 'تأیید',
            'revision_requested' => 'درخواست اصلاح',
            'rejected' => 'رد',
        ];
        ActivityLogger::record(
            $departmentHead,
            'proposal.reviewed.department_head',
            "{$departmentHead->name} نتیجهٔ بررسی مدیر گروه را برای «{$proposal->title}» ثبت کرد: {$decisionLabels[$validated['decision']]}.",
            'proposal',
            $proposal->id,
            $proposal->title,
            ['stage' => 'department_head', 'decision' => $validated['decision']],
        );

        return response()->json([
            'success' => true,
            'message' => 'نظر مدیر گروه با موفقیت ثبت شد.',
            'proposal' => $proposal->load([
                'keywords',
                'approvals.reviewer:id,name,role,roles',
            ]),
        ]);
    }

    /**
     * Filter proposals by the student's profile group, falling back to the
     * legacy user group only when no profile group is assigned.
     */
    private function whereStudentAcademicGroup(Builder $query, int $groupId): Builder
    {
        return $query->where(function (Builder $proposalScope) use ($groupId): void {
            // Use the group captured on submission for all non-legacy cases.
            // A later profile change must not move old work between managers.
            $proposalScope
                ->where('academic_group_id', $groupId)
                ->orWhere(function (Builder $legacyScope) use ($groupId): void {
                    $legacyScope
                        ->whereNull('academic_group_id')
                        ->whereHas('student', function ($studentQuery) use ($groupId): void {
                            $studentQuery
                                ->whereHas('studentProfile', function ($profileQuery) use ($groupId): void {
                                    $profileQuery->where('academic_group_id', $groupId);
                                })
                                ->orWhere(function ($fallbackQuery) use ($groupId): void {
                                    $fallbackQuery
                                        ->where('academic_group_id', $groupId)
                                        ->whereDoesntHave('studentProfile', function ($profileQuery): void {
                                            $profileQuery->whereNotNull('academic_group_id');
                                        });
                                });
                        });
                });
        });
    }
}
