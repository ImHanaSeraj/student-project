<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Proposal;
use App\Models\ProposalFile;
use App\Models\User;
use App\Services\Messaging\RelationshipLifecycleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class IndustryLiaisonWorkspaceController extends Controller
{
    /** Append an administrative follow-up, status change, or final result. */
    public function recordEvent(Request $request, int $proposalId)
    {
        $liaison = $request->user();
        $proposal = $this->findManagedApprovedProposal($liaison, $proposalId);
        $validated = $request->validate([
            'event_type' => ['required', 'in:follow_up,status,final_result'],
            'action_type' => ['required_if:event_type,follow_up', 'nullable', 'in:letter,phone,email,meeting,visit,other'],
            'title' => ['required_if:event_type,follow_up', 'nullable', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:10000', 'required_if:event_type,follow_up'],
            'occurred_at' => ['required', 'date'],
            'related_party' => ['nullable', 'string', 'max:255'],
            'outcome' => ['nullable', 'string', 'max:10000', 'required_if:event_type,final_result'],
            'administrative_status' => ['required_if:event_type,status', 'nullable', 'in:referred,in_progress,awaiting_response,completed,closed'],
            'result_status' => ['required_if:event_type,final_result', 'nullable', 'in:successful,partially_successful,unsuccessful,cancelled'],
        ], [
            'event_type.in' => 'نوع رویداد اداری معتبر نیست.',
            'action_type.required_if' => 'نوع اقدام پیگیری را انتخاب کنید.',
            'title.required_if' => 'عنوان پیگیری را وارد کنید.',
            'description.required_if' => 'شرح پیگیری را وارد کنید.',
            'occurred_at.required' => 'تاریخ اقدام الزامی است.',
            'administrative_status.required_if' => 'وضعیت اداری را انتخاب کنید.',
            'result_status.required_if' => 'نتیجه نهایی را انتخاب کنید.',
        ]);

        $event = DB::transaction(function () use ($proposal, $liaison, $validated) {
            // Re-check scope and referral under row lock so an out-of-scope
            // or changed proposal cannot receive an administrative event.
            $lockedProposal = $this->findManagedApprovedProposal($liaison, (int) $proposal->id, true);
            abort_unless($lockedProposal->industryEvents()->where('event_type', 'referral')->exists(), 404);

            $event = $lockedProposal->industryEvents()->create([
                'actor_id' => $liaison->id,
                'actor_name' => $liaison->name,
                'actor_role' => 'industry_liaison',
                'event_type' => $validated['event_type'],
                'action_type' => $validated['action_type'] ?? null,
                'title' => $validated['title'] ?? ($validated['event_type'] === 'status' ? 'تغییر وضعیت اداری' : 'ثبت نتیجه نهایی'),
                'description' => $validated['description'] ?? null,
                'occurred_at' => $validated['occurred_at'],
                'related_party' => $validated['related_party'] ?? null,
                'outcome' => $validated['outcome'] ?? null,
                'administrative_status' => $validated['administrative_status'] ?? null,
                'result_status' => $validated['result_status'] ?? null,
            ]);

            app(RelationshipLifecycleService::class)->reconcileProposal($lockedProposal);

            return $event;
        });

        return response()->json([
            'success' => true,
            'message' => 'رویداد اداری به‌صورت دائمی به تاریخچه افزوده شد.',
            'event' => $event,
        ], 201);
    }

    /** List actual stored files for a final approved and referred proposal. */
    public function files(Request $request, int $proposalId)
    {
        $proposal = $this->findManagedApprovedProposal($request->user(), $proposalId);
        $disk = Storage::disk(config('filesystems.default'));

        $files = $proposal->files()
            ->orderBy('id')
            ->get(['id', 'proposal_id', 'original_name', 'mime_type', 'file_size', 'file_type', 'file_path'])
            ->filter(fn (ProposalFile $file) => $disk->exists($file->file_path))
            ->map(fn (ProposalFile $file) => [
                'id' => $file->id,
                'original_name' => $file->original_name,
                'mime_type' => $file->mime_type,
                'file_size' => $file->file_size,
                'file_type' => $file->file_type,
                'file_type_label' => $this->fileTypeLabel($file->file_type),
                'download_name' => $this->safeDownloadName($file->original_name, $proposal, $file),
            ])
            ->values();

        return response()->json([
            'success' => true,
            'files' => $files,
            'archive_available' => $files->isNotEmpty() && class_exists(ZipArchive::class),
            'pdf_merge_available' => false,
        ]);
    }

    /** Download one real file registered against a managed approved proposal. */
    public function download(Request $request, int $proposalId, int $fileId)
    {
        $proposal = $this->findManagedApprovedProposal($request->user(), $proposalId);
        $file = $proposal->files()->whereKey($fileId)->firstOrFail();
        $disk = Storage::disk(config('filesystems.default'));

        abort_unless($disk->exists($file->file_path), 404, 'فایل ثبت‌شده در فضای ذخیره‌سازی موجود نیست.');

        return $disk->download(
            $file->file_path,
            $this->safeDownloadName($file->original_name, $proposal, $file),
            array_filter([
                'Content-Type' => $file->mime_type,
                'X-Content-Type-Options' => 'nosniff',
            ]),
        );
    }

    /** Package actual stored files for one approved proposal into a ZIP archive. */
    public function archive(Request $request, int $proposalId)
    {
        $proposal = $this->findManagedApprovedProposal($request->user(), $proposalId);

        if (!class_exists(ZipArchive::class)) {
            return response()->json([
                'success' => false,
                'message' => 'ساخت فایل ZIP روی سرور فعال نیست (افزونه PHP ZipArchive نصب نشده است).',
            ], 501);
        }

        $disk = Storage::disk(config('filesystems.default'));
        $files = $proposal->files()->orderBy('id')->get()
            ->filter(fn (ProposalFile $file) => $disk->exists($file->file_path));

        if ($files->isEmpty()) {
            abort(404, 'برای این پروپوزال فایل ثبت‌شده‌ای وجود ندارد.');
        }

        $temporaryPath = tempnam(sys_get_temp_dir(), 'student-project-');
        if ($temporaryPath === false) {
            abort(500, 'ساخت فایل فشرده موقت انجام نشد.');
        }

        try {
            $zip = new ZipArchive();
            if ($zip->open($temporaryPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                abort(500, 'ساخت فایل ZIP انجام نشد.');
            }

            $usedNames = [];
            foreach ($files as $file) {
                $contents = $disk->get($file->file_path);
                $entryName = $this->uniqueArchiveName(
                    $this->safeDownloadName($file->original_name, $proposal, $file),
                    $usedNames,
                );
                if (!is_string($contents) || !$zip->addFromString($entryName, $contents)) {
                    throw new \RuntimeException('A registered proposal file could not be added to the archive.');
                }
            }

            if (!$zip->close()) {
                throw new \RuntimeException('The proposal archive could not be finalized.');
            }

            return response()->download(
                $temporaryPath,
                $this->proposalArchiveName($proposal),
                [
                    'Content-Type' => 'application/zip',
                    'X-Content-Type-Options' => 'nosniff',
                ],
            )->deleteFileAfterSend(true);
        } catch (\Throwable $exception) {
            @unlink($temporaryPath);
            throw $exception;
        }
    }

    private function findManagedApprovedProposal(?User $liaison, int $proposalId, bool $lockForUpdate = false): Proposal
    {
        abort_unless($liaison, 401);
        $this->ensureIndustryLiaison($liaison);

        $groupIds = $liaison->managedAcademicGroups()
            ->where('academic_groups.is_active', true)
            ->pluck('academic_groups.id');

        $query = Proposal::query()
            ->whereKey($proposalId)
            ->where('status', 'approved')
            ->whereNotNull('approved_at')
            ->whereHas('industryEvents', fn ($events) => $events->where('event_type', 'referral'))
            ->where(function ($proposalScope) use ($groupIds) {
                $proposalScope
                    ->whereIn('academic_group_id', $groupIds)
                    ->orWhere(function ($legacyScope) use ($groupIds) {
                        $legacyScope
                            ->whereNull('academic_group_id')
                            ->whereHas('student', function ($studentQuery) use ($groupIds) {
                                $studentQuery
                                    ->whereHas('studentProfile', function ($profileQuery) use ($groupIds) {
                                        $profileQuery->whereIn('academic_group_id', $groupIds);
                                    })
                                    ->orWhere(function ($fallbackQuery) use ($groupIds) {
                                        $fallbackQuery
                                            ->whereIn('academic_group_id', $groupIds)
                                            ->whereDoesntHave('studentProfile', function ($profileQuery) {
                                                $profileQuery->whereNotNull('academic_group_id');
                                            });
                                    });
                            });
                    });
            });

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->firstOrFail();
    }

    private function ensureIndustryLiaison(User $user): void
    {
        abort_unless($user->hasRole('industry_liaison'), 403, 'فقط مسئول ارتباط با صنعت به این بخش دسترسی دارد.');
    }

    private function fileTypeLabel(?string $type): string
    {
        return match ($type) {
            'proposal_document' => 'فایل پروپوزال ثبت‌شده',
            'signed_form' => 'فرم یا سند امضاشده ثبت‌شده',
            'attachment' => 'پیوست ثبت‌شده',
            default => 'مدرک ثبت‌شده',
        };
    }

    private function safeDownloadName(string $originalName, Proposal $proposal, ProposalFile $file): string
    {
        $basename = basename(str_replace('\\', '/', $originalName));
        $clean = preg_replace('/[\x00-\x1F\x7F<>:"|?*]+/u', '_', trim($basename));
        $clean = is_string($clean) ? trim($clean, " .\t\n\r\0\x0B") : '';
        $clean = $clean !== '' ? $clean : 'document-'.$file->id;

        return 'proposal-'.$proposal->id.'-'.$clean;
    }

    private function proposalArchiveName(Proposal $proposal): string
    {
        return 'proposal-'.$proposal->id.'-documents.zip';
    }

    private function uniqueArchiveName(string $name, array &$usedNames): string
    {
        $candidate = $name;
        $index = 2;
        while (isset($usedNames[$candidate])) {
            $extension = pathinfo($name, PATHINFO_EXTENSION);
            $base = pathinfo($name, PATHINFO_FILENAME);
            $candidate = $base.'-'.$index.($extension !== '' ? '.'.$extension : '');
            $index++;
        }
        $usedNames[$candidate] = true;

        return $candidate;
    }
}
