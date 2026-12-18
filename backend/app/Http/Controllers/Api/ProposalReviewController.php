<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Proposal;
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
            'keywords',
            'approvals.reviewer:id,name,role,roles',
        ])
            ->where('supervisor_id', $supervisor->id)
            ->whereIn('status', [
                'supervisor_review',
                'submitted',
            ])
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'proposals' => $proposals,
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

        if (!$departmentHead->academic_group) {
            return response()->json([
                'success' => false,
                'message' => 'گروه آموزشی برای حساب مدیر گروه ثبت نشده است.',
            ], 422);
        }

        $proposals = Proposal::with([
            'student:id,name,email',
            'student.studentProfile',
            'supervisor:id,name',
            'keywords',
            'approvals.reviewer:id,name,role,roles',
        ])
            ->whereIn('status', [
                'supervisor_approved',
                'department_review',
            ])
            ->whereHas('student.studentProfile', function ($query) use ($departmentHead) {
                $query->where(
                    'academic_group',
                    $departmentHead->academic_group
                );
            })
            ->latest()
            ->get();

        $groupStatistics = Proposal::query()
            ->whereHas('student.studentProfile', function ($query) use ($departmentHead) {
                $query->where('academic_group', $departmentHead->academic_group);
            })
            ->selectRaw(
                'COUNT(*) as total, '
                . 'SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) as pending, '
                . 'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as approved, '
                . 'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as rejected',
                ['supervisor_approved', 'department_review', 'approved', 'rejected']
            )
            ->first();

        $recentActivity = Proposal::with('student:id,name')
            ->whereHas('student.studentProfile', function ($query) use ($departmentHead) {
                $query->where('academic_group', $departmentHead->academic_group);
            })
            ->latest('updated_at')
            ->limit(3)
            ->get(['id', 'student_id', 'title', 'status', 'updated_at']);

        return response()->json([
            'success' => true,
            'academic_group' => $departmentHead->academic_group,
            'proposals' => $proposals,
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

            // Only proposals in supervisor review can be reviewed.
            if (!in_array($proposal->status, [
                'submitted',
                'supervisor_review',
            ], true)) {
                abort(409, 'این پروپوزال در مرحله بررسی استاد راهنما نیست.');
            }

            // Save a new review history record.
            $proposal->approvals()->create([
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

            return $proposal;
        });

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

        if (!$departmentHead->academic_group) {
            return response()->json([
                'success' => false,
                'message' => 'گروه آموزشی برای حساب مدیر گروه ثبت نشده است.',
            ], 422);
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
            $departmentHead
        ) {
            $proposal = Proposal::with('student.studentProfile')
                ->where('id', $id)
                ->lockForUpdate()
                ->firstOrFail();

            // Verify the proposal's academic group.
            $studentGroup = $proposal->student->studentProfile->academic_group ?? null;

            if (
                !$studentGroup ||
                $studentGroup !== $departmentHead->academic_group
            ) {
                abort(403, 'این پروپوزال متعلق به گروه آموزشی شما نیست.');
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
            $proposal->approvals()->create([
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

            return $proposal;
        });

        return response()->json([
            'success' => true,
            'message' => 'نظر مدیر گروه با موفقیت ثبت شد.',
            'proposal' => $proposal->load([
                'keywords',
                'approvals.reviewer:id,name,role,roles',
            ]),
        ]);
    }
}
