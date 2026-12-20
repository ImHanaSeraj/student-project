<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Proposal;
use App\Models\ProposalFile;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class IndustryLiaisonWorkspaceController extends Controller
{
    private const RESET_CONFIRMATION = 'RESET INDUSTRY LIAISON';

    /** Remove only the authenticated liaison's panel-specific group assignments. */
    public function reset(Request $request)
    {
        $liaison = $request->user();
        $this->ensureIndustryLiaison($liaison);

        $validated = $request->validate([
            'confirmation' => ['required', 'string', 'in:'.self::RESET_CONFIRMATION],
        ], [
            'confirmation.in' => 'عبارت تأیید عملیات ریست معتبر نیست.',
        ]);

        DB::transaction(function () use ($liaison, $validated) {
            // Lock the liaison row and the only liaison-owned workspace state.
            User::query()->whereKey($liaison->id)->lockForUpdate()->firstOrFail();
            $liaison->managedAcademicGroups()->detach();

            ActivityLogger::record(
                $liaison,
                'industry_liaison.workspace_reset',
                'مسئول ارتباط با صنعت ارتباط گروه‌های تحت مدیریت این پنل را بازنشانی کرد.',
                'industry_liaison_workspace',
                (int) $liaison->id,
                $liaison->name,
                ['reset_scope' => 'liaison_academic_group_assignments_only'],
            );
        });

        return response()->json([
            'success' => true,
            'message' => 'ارتباط گروه‌های اختصاص‌یافته به پنل بازنشانی شد. حساب‌ها، گروه‌ها، پروپوزال‌ها، فایل‌ها و سوابق بررسی مشترک دست‌نخورده باقی ماندند.',
        ]);
    }

    /** List actual stored files for a final approved proposal. */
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
            array_filter(['Content-Type' => $file->mime_type]),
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
                ['Content-Type' => 'application/zip'],
            )->deleteFileAfterSend(true);
        } catch (\Throwable $exception) {
            @unlink($temporaryPath);
            throw $exception;
        }
    }

    private function findManagedApprovedProposal(?User $liaison, int $proposalId): Proposal
    {
        abort_unless($liaison, 401);
        $this->ensureIndustryLiaison($liaison);

        $groupIds = $liaison->managedAcademicGroups()
            ->where('academic_groups.is_active', true)
            ->pluck('academic_groups.id');

        return Proposal::query()
            ->whereKey($proposalId)
            ->where('status', 'approved')
            ->whereNotNull('approved_at')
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
            })
            ->firstOrFail();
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
