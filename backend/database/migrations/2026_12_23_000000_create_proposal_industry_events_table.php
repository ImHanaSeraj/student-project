<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('proposal_industry_events')) {
            return;
        }

        Schema::create('proposal_industry_events', function (Blueprint $table) {
            $table->id();
            // RESTRICT is deliberate: a case with permanent liaison history
            // cannot be removed by a proposal reset or another cascade.
            $table->foreignId('proposal_id')->constrained('proposals')->restrictOnDelete();
            // Identity snapshots are stored without a user FK so deleting an
            // account cannot rewrite the historical actor record.
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name')->nullable();
            $table->string('actor_role', 40)->nullable();
            $table->string('event_type', 40);
            $table->string('action_type', 40)->nullable();
            $table->string('title', 200)->nullable();
            $table->text('description')->nullable();
            $table->timestamp('occurred_at');
            $table->string('related_party')->nullable();
            $table->text('outcome')->nullable();
            $table->string('administrative_status', 40)->nullable();
            $table->string('result_status', 40)->nullable();
            // Append-only records intentionally have no updated_at column.
            $table->timestamp('created_at')->useCurrent();

            $table->index(['proposal_id', 'event_type', 'id'], 'proposal_industry_events_type_idx');
            $table->index(['proposal_id', 'id'], 'proposal_industry_events_timeline_idx');
        });

        // Historical final approvals are the authoritative referral trigger.
        // Record a one-time referral event for existing approved cases without
        // changing any proposal or approval rows.
        if (Schema::hasTable('proposal_approvals')) {
            DB::table('proposals as p')
                ->join('proposal_approvals as a', function ($join) {
                    $join->on('a.proposal_id', '=', 'p.id')
                        ->where('a.stage', '=', 'department_head')
                        ->where('a.decision', '=', 'approved');
                })
                ->join('users as u', 'u.id', '=', 'a.reviewer_id')
                ->whereRaw('a.id = (SELECT MAX(a2.id) FROM proposal_approvals a2 WHERE a2.proposal_id = p.id AND a2.stage = ? AND a2.decision = ?)', ['department_head', 'approved'])
                ->where('p.status', '=', 'approved')
                ->whereNotNull('p.approved_at')
                ->whereNotExists(function ($query) {
                    $query->selectRaw('1')
                        ->from('proposal_industry_events as e')
                        ->whereColumn('e.proposal_id', 'p.id')
                        ->where('e.event_type', '=', 'referral');
                })
                ->select([
                    'p.id as proposal_id',
                    'a.reviewer_id as actor_id',
                    'u.name as actor_name',
                    'u.role as actor_role',
                    'p.approved_at as occurred_at',
                ])
                ->orderBy('p.id')
                ->chunk(300, function ($rows): void {
                    foreach ($rows as $row) {
                        DB::table('proposal_industry_events')->insert([
                            'proposal_id' => $row->proposal_id,
                            'actor_id' => $row->actor_id,
                            'actor_name' => $row->actor_name,
                            'actor_role' => $row->actor_role,
                            'event_type' => 'referral',
                            'title' => 'ارجاع به ارتباط با صنعت',
                            'description' => 'ارجاع اداری پس از تأیید نهایی مدیر گروه ثبت شد.',
                            'occurred_at' => $row->occurred_at,
                            'administrative_status' => 'referred',
                            'created_at' => now(),
                        ]);
                    }
                });
        }
    }

    public function down(): void
    {
        // Deliberately irreversible: rolling this migration back would erase
        // the permanent administrative audit trail.
        throw new LogicException('The administrative liaison event history is permanent and cannot be dropped.');
    }
};
