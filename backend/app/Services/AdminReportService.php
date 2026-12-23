<?php

namespace App\Services;

use App\Models\Proposal;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Database-backed aggregate reports for the system administrator.
 * Proposal-level filters are shared across every report section. Date ranges
 * are applied to the timestamp of each dataset (created_at, reviewed_at, or
 * occurred_at), so a review of an older proposal remains reportable.
 */
class AdminReportService
{
    public const STATUSES = [
        'draft', 'submitted', 'supervisor_review', 'revision_requested',
        'supervisor_approved', 'department_review', 'approved', 'rejected',
    ];

    public function overview(array $filters): array
    {
        $scope = $this->scopedProposals($filters);
        $proposals = $this->applyDateFilter(clone $scope, 'proposals.created_at', $filters);
        $statusCounts = (clone $proposals)
            ->selectRaw('proposals.status, COUNT(*) as total')
            ->groupBy('proposals.status')
            ->pluck('total', 'status');
        $statuses = array_fill_keys(self::STATUSES, 0);
        foreach ($statusCounts as $status => $count) {
            if (array_key_exists($status, $statuses)) $statuses[$status] = (int) $count;
        }

        $proposalStats = (clone $proposals)->selectRaw(
            'COUNT(*) as proposals, '
            . "SUM(CASE WHEN status IN ('submitted','supervisor_review','supervisor_approved','department_review','revision_requested') THEN 1 ELSE 0 END) as pending_proposals, "
            . "SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved_proposals, "
            . "SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected_proposals"
        )->first();

        $reviewQuery = $this->reviewQuery($filters);
        $reviewTotals = (clone $reviewQuery)->selectRaw(
            'COUNT(*) as total, '
            . "SUM(CASE WHEN pa.decision = 'approved' THEN 1 ELSE 0 END) as approved, "
            . "SUM(CASE WHEN pa.decision = 'revision_requested' THEN 1 ELSE 0 END) as revision_requested, "
            . "SUM(CASE WHEN pa.decision = 'rejected' THEN 1 ELSE 0 END) as rejected"
        )->first();
        $reviewers = (clone $reviewQuery)
            ->selectRaw(
                'pa.reviewer_id as user_id, r.name as user_name, pa.stage, '
                . 'COUNT(*) as actions, COUNT(DISTINCT pa.proposal_id) as proposals_reviewed, '
                . "SUM(CASE WHEN pa.decision = 'approved' THEN 1 ELSE 0 END) as approved, "
                . "SUM(CASE WHEN pa.decision = 'revision_requested' THEN 1 ELSE 0 END) as revision_requested, "
                . "SUM(CASE WHEN pa.decision = 'rejected' THEN 1 ELSE 0 END) as rejected, "
                . 'MAX(COALESCE(pa.reviewed_at, pa.created_at)) as last_action_at'
            )
            ->groupBy('pa.reviewer_id', 'r.name', 'pa.stage')
            ->orderByDesc('actions')
            ->get()
            ->map(fn ($row) => [
                'user_id' => (int) $row->user_id,
                'user_name' => $row->user_name,
                'stage' => $row->stage,
                'actions' => (int) $row->actions,
                'proposals_reviewed' => (int) $row->proposals_reviewed,
                'approved' => (int) $row->approved,
                'revision_requested' => (int) $row->revision_requested,
                'rejected' => (int) $row->rejected,
                'last_action_at' => $row->last_action_at,
            ])->values();

        $liaisonQuery = $this->liaisonQuery($filters);
        $liaisonTotals = (clone $liaisonQuery)->selectRaw(
            'COUNT(*) as actions, COUNT(DISTINCT ie.proposal_id) as proposals, '
            . "SUM(CASE WHEN ie.event_type = 'follow_up' THEN 1 ELSE 0 END) as follow_ups, "
            . "SUM(CASE WHEN ie.event_type = 'status' THEN 1 ELSE 0 END) as status_changes, "
            . "SUM(CASE WHEN ie.event_type = 'final_result' THEN 1 ELSE 0 END) as final_results"
        )->first();
        $liaisons = (clone $liaisonQuery)
            ->selectRaw(
                'ie.actor_id as user_id, COALESCE(ie.actor_name, r.name, ?) as user_name, '
                . 'COUNT(*) as actions, COUNT(DISTINCT ie.proposal_id) as proposals, '
                . "SUM(CASE WHEN ie.event_type = 'follow_up' THEN 1 ELSE 0 END) as follow_ups, "
                . "SUM(CASE WHEN ie.event_type = 'status' THEN 1 ELSE 0 END) as status_changes, "
                . "SUM(CASE WHEN ie.event_type = 'final_result' THEN 1 ELSE 0 END) as final_results, "
                . 'MAX(ie.occurred_at) as last_action_at',
                ['مسئول حذف‌شده'],
            )
            ->groupBy('ie.actor_id', 'ie.actor_name', 'r.name')
            ->orderByDesc('actions')
            ->get()
            ->map(fn ($row) => [
                'user_id' => $row->user_id === null ? null : (int) $row->user_id,
                'user_name' => $row->user_name,
                'actions' => (int) $row->actions,
                'proposals' => (int) $row->proposals,
                'follow_ups' => (int) $row->follow_ups,
                'status_changes' => (int) $row->status_changes,
                'final_results' => (int) $row->final_results,
                'last_action_at' => $row->last_action_at,
            ])->values();

        $groups = $this->groupBreakdown($filters);
        $trend = $this->trend($filters);
        $roleCounts = array_fill_keys(User::ROLES, 0);
        foreach (User::query()->where('is_anonymized', false)->select(['role', 'roles'])->cursor() as $account) {
            foreach (User::ROLES as $role) {
                if ($account->hasRole($role)) $roleCounts[$role]++;
            }
        }
        $reportUsers = User::query()
            ->where('is_anonymized', false)
            ->select(['id', 'name', 'role', 'roles', 'is_active'])
            ->orderBy('name')
            ->get()
            ->filter(fn (User $account) => $account->hasAnyRole('supervisor', 'department_head', 'industry_liaison'))
            ->map(fn (User $account) => [
                'id' => (int) $account->id,
                'name' => $account->name,
                'roles' => array_values(array_intersect($account->roleNames(), ['supervisor', 'department_head', 'industry_liaison'])),
                'is_active' => (bool) $account->is_active,
            ])->values();

        return [
            'success' => true,
            'filters' => $filters,
            'stats' => [
                'users' => User::where('is_anonymized', false)->count(),
                'active_users' => User::where('is_anonymized', false)->where('is_active', true)->count(),
                'inactive_users' => User::where('is_anonymized', false)->where('is_active', false)->count(),
                'proposals' => (int) ($proposalStats->proposals ?? 0),
                'pending_proposals' => (int) ($proposalStats->pending_proposals ?? 0),
                'approved_proposals' => (int) ($proposalStats->approved_proposals ?? 0),
                'rejected_proposals' => (int) ($proposalStats->rejected_proposals ?? 0),
                'review_actions' => (int) ($reviewTotals->total ?? 0),
                'approved_reviews' => (int) ($reviewTotals->approved ?? 0),
                'revision_requests' => (int) ($reviewTotals->revision_requested ?? 0),
                'rejected_reviews' => (int) ($reviewTotals->rejected ?? 0),
                'liaison_actions' => (int) ($liaisonTotals->actions ?? 0),
                'liaison_follow_ups' => (int) ($liaisonTotals->follow_ups ?? 0),
                'liaison_status_changes' => (int) ($liaisonTotals->status_changes ?? 0),
                'liaison_final_results' => (int) ($liaisonTotals->final_results ?? 0),
                'groups' => $groups->count(),
                'active_groups' => DB::table('academic_groups')->where('is_active', true)->count(),
            ],
            'role_counts' => $roleCounts,
            'proposal_statuses' => $statuses,
            'trend' => $trend['items'],
            'trend_granularity' => $trend['granularity'],
            'group_breakdown' => $groups,
            'reviewer_performance' => $reviewers,
            'liaison_performance' => $liaisons,
            'report_users' => $reportUsers,
        ];
    }

    /** Stream a filter-consistent CSV containing proposal, review, and liaison action rows. */
    public function writeCsv(array $filters, $output): void
    {
        fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, ['نوع رکورد', 'تاریخ اقدام/ثبت', 'کد رهگیری', 'عنوان پروپوزال', 'وضعیت', 'گروه آموزشی', 'مسئول', 'مرحله یا نوع اقدام', 'نتیجه یا شرح']);

        $proposals = $this->applyDateFilter($this->scopedProposals($filters), 'proposals.created_at', $filters)
            ->with([
                'student:id,name,email',
                'supervisor:id,name,email',
                'academicGroup:id,name',
            ]);
        $proposals->orderBy('proposals.id')->chunk(500, function ($rows) use ($output): void {
            foreach ($rows as $proposal) {
                $this->putCsvRow($output, [
                    'پروپوزال', $proposal->created_at?->toISOString(), $proposal->tracking_code,
                    $proposal->title, $proposal->status, $proposal->academicGroup?->name ?? 'بدون گروه',
                    $proposal->supervisor?->name, '', '',
                ]);
            }
        });

        $this->reviewQuery($filters)
            ->select([
                'pa.id as review_id', DB::raw('COALESCE(pa.reviewed_at, pa.created_at) as action_at'), 'pa.decision', 'pa.stage',
                'pa.reviewer_id', 'r.name as reviewer_name', 'p.id as proposal_id',
                'p.tracking_code', 'p.title', 'p.status', 'g.name as group_name', 'p.supervisor_id',
                's.name as supervisor_name',
            ])
            ->leftJoin('academic_groups as g', 'g.id', '=', 'p.academic_group_id')
            ->leftJoin('users as s', 's.id', '=', 'p.supervisor_id')
            ->orderBy('pa.id')
            ->chunkById(500, function ($rows) use ($output): void {
                foreach ($rows as $row) {
                    $this->putCsvRow($output, [
                        'اقدام بررسی', $row->action_at, $row->tracking_code, $row->title, $row->status,
                        $row->group_name ?? 'بدون گروه', $row->reviewer_name,
                        $row->stage.' / '.$row->decision, '',
                    ]);
                }
            }, 'pa.id', 'review_id');

        $this->liaisonQuery($filters)
            ->select([
                'ie.id as event_id', 'ie.occurred_at', 'ie.event_type', 'ie.action_type', 'ie.title',
                'ie.description', 'ie.outcome', 'ie.administrative_status', 'ie.result_status',
                'ie.actor_name', 'ie.actor_id', 'p.tracking_code', 'p.title as proposal_title',
                'p.status', 'g.name as group_name',
            ])
            ->leftJoin('academic_groups as g', 'g.id', '=', 'p.academic_group_id')
            ->orderBy('ie.id')
            ->chunkById(500, function ($rows) use ($output): void {
                foreach ($rows as $row) {
                    $this->putCsvRow($output, [
                        'اقدام ارتباط با صنعت', $row->occurred_at, $row->tracking_code, $row->proposal_title,
                        $row->status, $row->group_name ?? 'بدون گروه', $row->actor_name,
                        trim(implode(' / ', array_filter([$row->event_type, $row->action_type, $row->title, $row->administrative_status, $row->result_status]))),
                        $row->outcome ?: $row->description,
                    ]);
                }
            }, 'ie.id', 'event_id');
    }

    private function putCsvRow($output, array $cells): void
    {
        $safe = array_map(function ($value): string {
            $value = (string) ($value ?? '');
            return preg_match('/^[\s]*[=+@\-]/u', $value) ? "'".$value : $value;
        }, $cells);
        fputcsv($output, $safe);
    }

    private function scopedProposals(array $filters): EloquentBuilder
    {
        $query = Proposal::query();
        if (!empty($filters['status'])) $query->where('proposals.status', $filters['status']);
        if (!empty($filters['group_id'])) $query->where('proposals.academic_group_id', $filters['group_id']);

        if (!empty($filters['q'])) {
            $search = trim($filters['q']);
            $query->where(function (EloquentBuilder $builder) use ($search): void {
                $builder->where('proposals.title', 'like', "%{$search}%")
                    ->orWhere('proposals.tracking_code', 'like', "%{$search}%")
                    ->orWhereHas('student', fn (EloquentBuilder $student) => $student
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"))
                    ->orWhereHas('supervisor', fn (EloquentBuilder $supervisor) => $supervisor
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"))
                    ->orWhereHas('approvals.reviewer', fn (EloquentBuilder $reviewer) => $reviewer
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"))
                    ->orWhereHas('industryEvents', fn (EloquentBuilder $events) => $events
                        ->where('actor_name', 'like', "%{$search}%")
                        ->orWhere('title', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%"));
            });
        }

        if (!empty($filters['user_id'])) {
            $userId = (int) $filters['user_id'];
            $query->where(function (EloquentBuilder $builder) use ($userId): void {
                $builder->where('proposals.student_id', $userId)
                    ->orWhere('proposals.supervisor_id', $userId)
                    ->orWhereHas('approvals', fn (EloquentBuilder $approvals) => $approvals->where('reviewer_id', $userId))
                    ->orWhereHas('industryEvents', fn (EloquentBuilder $events) => $events->where('actor_id', $userId));
            });
        }

        return $query;
    }

    private function applyDateFilter(EloquentBuilder|QueryBuilder $query, string $column, array $filters): EloquentBuilder|QueryBuilder
    {
        if (!empty($filters['from'])) $query->whereDate($column, '>=', $filters['from']);
        if (!empty($filters['to'])) $query->whereDate($column, '<=', $filters['to']);
        return $query;
    }

    private function applyReviewDateFilter(QueryBuilder $query, array $filters): QueryBuilder
    {
        $date = 'DATE(COALESCE(pa.reviewed_at, pa.created_at))';
        if (!empty($filters['from'])) $query->whereRaw("{$date} >= ?", [$filters['from']]);
        if (!empty($filters['to'])) $query->whereRaw("{$date} <= ?", [$filters['to']]);
        return $query;
    }

    private function reviewQuery(array $filters): QueryBuilder
    {
        $query = DB::table('proposal_approvals as pa')
            ->join('proposals as p', 'p.id', '=', 'pa.proposal_id')
            ->leftJoin('users as r', 'r.id', '=', 'pa.reviewer_id')
            ->whereIn('p.id', $this->scopedProposals($filters)->select('proposals.id'))
            ->whereIn('pa.stage', ['supervisor', 'department_head'])
            ->where('pa.decision', '<>', 'pending');
        $this->applyReviewDateFilter($query, $filters);
        if (!empty($filters['user_id'])) $query->where('pa.reviewer_id', (int) $filters['user_id']);
        return $query;
    }

    private function liaisonQuery(array $filters): QueryBuilder
    {
        $query = DB::table('proposal_industry_events as ie')
            ->join('proposals as p', 'p.id', '=', 'ie.proposal_id')
            ->leftJoin('users as r', 'r.id', '=', 'ie.actor_id')
            ->whereIn('p.id', $this->scopedProposals($filters)->select('proposals.id'))
            ->where('ie.actor_role', 'industry_liaison')
            ->whereIn('ie.event_type', ['follow_up', 'status', 'final_result']);
        $this->applyDateFilter($query, 'ie.occurred_at', $filters);
        if (!empty($filters['user_id'])) $query->where('ie.actor_id', (int) $filters['user_id']);
        return $query;
    }

    private function groupBreakdown(array $filters)
    {
        $proposalQuery = DB::table('proposals as p')
            ->leftJoin('academic_groups as g', 'g.id', '=', 'p.academic_group_id')
            ->whereIn('p.id', $this->scopedProposals($filters)->select('proposals.id'));
        $this->applyDateFilter($proposalQuery, 'p.created_at', $filters);
        $proposalGroups = $proposalQuery->selectRaw(
            'p.academic_group_id as group_id, COALESCE(g.name, ?) as group_name, COUNT(*) as proposals, '
            . "SUM(CASE WHEN p.status = 'approved' THEN 1 ELSE 0 END) as approved, "
            . "SUM(CASE WHEN p.status = 'rejected' THEN 1 ELSE 0 END) as rejected, "
            . "SUM(CASE WHEN p.status IN ('submitted','supervisor_review','supervisor_approved','department_review','revision_requested') THEN 1 ELSE 0 END) as pending",
            ['بدون گروه'],
        )->groupBy('p.academic_group_id', 'g.name')->get()
            ->keyBy(fn ($row) => $row->group_id === null ? 'none' : (string) $row->group_id);

        $reviewGroups = $this->reviewQuery($filters)
            ->selectRaw('p.academic_group_id as group_id, COUNT(*) as actions')
            ->groupBy('p.academic_group_id')->get()
            ->keyBy(fn ($row) => $row->group_id === null ? 'none' : (string) $row->group_id);
        $liaisonGroups = $this->liaisonQuery($filters)
            ->selectRaw("p.academic_group_id as group_id, SUM(CASE WHEN ie.event_type = 'follow_up' THEN 1 ELSE 0 END) as follow_ups")
            ->groupBy('p.academic_group_id')->get()
            ->keyBy(fn ($row) => $row->group_id === null ? 'none' : (string) $row->group_id);

        $groupNames = DB::table('academic_groups')->pluck('name', 'id');
        $keys = $proposalGroups->keys()
            ->merge($reviewGroups->keys())
            ->merge($liaisonGroups->keys())
            ->unique()
            ->values();

        return $keys->map(function (string|int $key) use ($proposalGroups, $reviewGroups, $liaisonGroups, $groupNames): array {
            $key = (string) $key;
            $proposalRow = $proposalGroups->get($key);
            $reviewRow = $reviewGroups->get($key);
            $liaisonRow = $liaisonGroups->get($key);
            $groupId = $key === 'none' ? null : (int) $key;
            return [
                'group_id' => $groupId,
                'group_name' => $proposalRow->group_name ?? ($groupId === null ? 'بدون گروه' : ($groupNames[$groupId] ?? 'گروه آموزشی')),
                'proposals' => (int) ($proposalRow->proposals ?? 0),
                'approved' => (int) ($proposalRow->approved ?? 0),
                'rejected' => (int) ($proposalRow->rejected ?? 0),
                'pending' => (int) ($proposalRow->pending ?? 0),
                'review_actions' => (int) ($reviewRow->actions ?? 0),
                'liaison_follow_ups' => (int) ($liaisonRow->follow_ups ?? 0),
            ];
        })->sortByDesc('proposals')->values();
    }

    private function trend(array $filters): array
    {
        $end = isset($filters['to']) ? Carbon::parse($filters['to'])->endOfDay() : now()->endOfDay();
        $start = isset($filters['from']) ? Carbon::parse($filters['from'])->startOfDay() : $end->copy()->subDays(29)->startOfDay();
        if ($start->gt($end)) $end = $start->copy()->endOfDay();
        $monthly = $start->diffInDays($end) > 90;
        $bucketStart = $monthly ? $start->copy()->startOfMonth() : $start->copy()->startOfDay();
        $bucketEnd = $monthly ? $end->copy()->startOfMonth() : $end->copy()->startOfDay();
        $step = $monthly ? '1 month' : '1 day';
        $format = $monthly ? 'Y-m' : 'Y-m-d';
        $items = collect(CarbonPeriod::create($bucketStart, $step, $bucketEnd))
            ->map(fn (Carbon $date) => [
                'date' => $date->format($format), 'proposals' => 0, 'reviews' => 0, 'liaison_actions' => 0,
            ])->keyBy('date');

        $proposalQuery = DB::table('proposals as p')->whereIn('p.id', $this->scopedProposals($filters)->select('proposals.id'));
        $proposalQuery->whereBetween('p.created_at', [$start->toDateTimeString(), $end->toDateTimeString()]);
        $this->mergeTrendCounts($items, $proposalQuery, 'p.created_at', 'proposals', $monthly);

        $reviewQuery = $this->reviewQuery($filters)->whereRaw('COALESCE(pa.reviewed_at, pa.created_at) BETWEEN ? AND ?', [$start->toDateTimeString(), $end->toDateTimeString()]);
        $this->mergeTrendCounts($items, $reviewQuery, 'COALESCE(pa.reviewed_at, pa.created_at)', 'reviews', $monthly);

        $liaisonQuery = $this->liaisonQuery($filters)->whereBetween('ie.occurred_at', [$start->toDateTimeString(), $end->toDateTimeString()]);
        $this->mergeTrendCounts($items, $liaisonQuery, 'ie.occurred_at', 'liaison_actions', $monthly);

        return ['granularity' => $monthly ? 'month' : 'day', 'items' => $items->values()];
    }

    private function mergeTrendCounts($items, QueryBuilder $query, string $column, string $key, bool $monthly): void
    {
        $expression = $this->dateBucketExpression($column, $monthly);
        $counts = $query->selectRaw("{$expression} as bucket, COUNT(*) as total")
            ->groupBy(DB::raw($expression))
            ->pluck('total', 'bucket');
        foreach ($counts as $bucket => $total) {
            $bucket = (string) $bucket;
            if (!$items->has($bucket)) continue;
            $item = $items->get($bucket);
            $item[$key] = (int) $total;
            $items->put($bucket, $item);
        }
    }

    private function dateBucketExpression(string $column, bool $monthly): string
    {
        if (!$monthly) return "DATE({$column})";
        return match (DB::getDriverName()) {
            'mysql', 'mariadb' => "DATE_FORMAT({$column}, '%Y-%m')",
            'pgsql' => "TO_CHAR({$column}, 'YYYY-MM')",
            default => "strftime('%Y-%m', {$column})",
        };
    }
}
