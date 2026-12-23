<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicGroup;
use App\Models\Proposal;
use App\Models\ProposalFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StudentProposalFileController extends Controller
{
    public function store(Request $request, int $proposalId)
    {
        $this->ensureStudent($request);
        $student = $request->user();
        $proposal = Proposal::query()
            ->where('student_id', $student->id)
            ->whereKey($proposalId)
            ->firstOrFail();
        abort_if($proposal->status === 'rejected', 409, 'پروپوزال رد نهایی شده و دیگر قابل تغییر نیست.');

        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,doc,docx,odt,rtf,jpg,jpeg,png', 'extensions:pdf,doc,docx,odt,rtf,jpg,jpeg,png', 'max:20480'],
            'file_type' => ['nullable', Rule::in(['proposal_document', 'attachment', 'other'])],
        ], [
            'file.required' => 'انتخاب فایل الزامی است.',
            'file.mimes' => 'محتوای فایل مجاز نیست؛ PDF، Word، ODT، RTF و تصویر قابل بارگذاری است.',
            'file.extensions' => 'پسوند فایل مجاز نیست؛ PDF، Word، ODT، RTF و تصویر قابل بارگذاری است.',
            'file.max' => 'حداکثر اندازه فایل ۲۰ مگابایت است.',
        ]);

        $uploaded = $validated['file'];
        if (
            strtolower($uploaded->getClientOriginalExtension()) === 'pdf'
            && ! $this->hasValidPdfContent($uploaded->getRealPath())
        ) {
            throw ValidationException::withMessages([
                'file' => ['محتوای واقعی فایل با قالب PDF مطابقت ندارد.'],
            ]);
        }

        $diskName = config('filesystems.default');
        $diskVisibility = config('filesystems.disks.'.$diskName.'.visibility');
        abort_if($diskName === 'public' || $diskVisibility === 'public', 500, 'فضای ذخیره‌سازی فایل‌های پروپوزال باید خصوصی باشد.');
        $directory = 'proposals/'.$proposal->id;
        $storedName = Str::uuid()->toString().'.'.$uploaded->extension();

        $file = DB::transaction(function () use ($student, $proposalId, $diskName, $directory, $storedName, $uploaded, $validated) {
            $lockedProposal = Proposal::query()
                ->where('student_id', $student->id)
                ->whereKey($proposalId)
                ->lockForUpdate()
                ->firstOrFail();
            abort_if($lockedProposal->status === 'rejected', 409, 'پروپوزال رد نهایی شده و دیگر قابل تغییر نیست.');

            $path = $uploaded->storeAs($directory, $storedName, $diskName);
            if (!$path) {
                abort(500, 'ذخیره فایل در فضای خصوصی سرور انجام نشد.');
            }

            try {
                return $lockedProposal->files()->create([
                    'uploaded_by' => $student->id,
                    'original_name' => $this->cleanOriginalName($uploaded->getClientOriginalName()),
                    'stored_name' => $storedName,
                    'file_path' => $path,
                    'mime_type' => $uploaded->getMimeType(),
                    'file_size' => $uploaded->getSize(),
                    'file_type' => $validated['file_type'] ?? 'attachment',
                ]);
            } catch (\Throwable $exception) {
                Storage::disk($diskName)->delete($path);
                throw $exception;
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'فایل با موفقیت بارگذاری شد.',
            'file' => $this->fileMetadata($file),
        ], 201);
    }

    public function download(Request $request, int $proposalId, int $fileId)
    {
        return $this->serveFile($request, $proposalId, $fileId, false);
    }

    public function view(Request $request, int $proposalId, int $fileId)
    {
        return $this->serveFile($request, $proposalId, $fileId, true);
    }

    private function serveFile(Request $request, int $proposalId, int $fileId, bool $inline)
    {
        $proposal = $this->findAccessibleProposal($request, $proposalId);
        $file = $proposal->files()->whereKey($fileId)->firstOrFail();
        $disk = Storage::disk(config('filesystems.default'));

        abort_unless($disk->exists($file->file_path), 404, 'فایل در فضای ذخیره‌سازی موجود نیست.');

        $name = $this->cleanOriginalName($file->original_name);
        $safeInline = $inline && in_array($file->mime_type, [
            'application/pdf', 'image/jpeg', 'image/png', 'image/gif', 'image/webp',
        ], true);
        $disposition = $safeInline ? 'inline' : 'attachment';
        $headers = [
            'Content-Type' => $file->mime_type ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => $disposition.'; filename="'.addcslashes($name, '"\\').'"; filename*=UTF-8\'\''.rawurlencode($name),
        ];

        $stream = $disk->readStream($file->file_path);
        abort_unless(is_resource($stream), 404, 'فایل در فضای ذخیره‌سازی موجود نیست.');

        return response()->stream(function () use ($stream) {
            fpassthru($stream);
            fclose($stream);
        }, 200, $headers);
    }

    public function metadata(Request $request, int $proposalId)
    {
        $proposal = $this->findAccessibleProposal($request, $proposalId);

        return response()->json([
            'success' => true,
            'files' => $proposal->files()->orderBy('id')->get()->map(
                fn (ProposalFile $file) => $this->fileMetadata($file)
            )->values(),
        ]);
    }

    private function ensureStudent(Request $request): void
    {
        abort_unless($request->user()?->hasRole('student'), 403, 'فقط دانشجویان به این بخش دسترسی دارند.');
    }

    private function findAccessibleProposal(Request $request, int $proposalId): Proposal
    {
        $user = $request->user();
        abort_unless(
            $user && ($user->hasRole('student') || $user->hasRole('supervisor') || $user->hasRole('department_head')),
            403,
            'فقط دانشجو، استاد راهنمای مسئول یا مدیر گروه مرتبط به فایل‌های پروپوزال دسترسی دارند.'
        );

        return Proposal::query()
            ->whereKey($proposalId)
            ->where(function ($query) use ($user): void {
                if ($user->hasRole('student')) {
                    $query->orWhere('student_id', $user->id);
                }
                if ($user->hasRole('supervisor')) {
                    $query->orWhere('supervisor_id', $user->id);
                }
                if ($user->hasRole('department_head')) {
                    $group = $user->academicGroup
                        ?: AcademicGroup::query()->where('name', $user->academic_group)->first();
                    if ($group) {
                        $query->orWhere(function ($managerScope) use ($group): void {
                            $managerScope
                                ->where(function ($workflow) {
                                    $workflow->whereIn('status', ['supervisor_approved', 'department_review', 'approved'])
                                        ->orWhere(function ($revision) {
                                            $revision->where('status', 'revision_requested')
                                                ->where('revision_stage', 'department_head');
                                        })
                                        ->orWhere(function ($rejected) {
                                            $rejected->where('status', 'rejected')
                                                ->whereHas('approvals', fn ($approvalQuery) => $approvalQuery->where('stage', 'department_head'));
                                        });
                                })
                                ->where(function ($proposalGroup) use ($group): void {
                                    // Historical group is frozen on the proposal. Fall back to
                                    // student profile/account only for legacy rows without it.
                                    $proposalGroup
                                        ->where('academic_group_id', $group->id)
                                        ->orWhere(function ($legacyGroup) use ($group): void {
                                            $legacyGroup
                                                ->whereNull('academic_group_id')
                                                ->whereHas('student', function ($studentQuery) use ($group): void {
                                                    $studentQuery
                                                        ->whereHas('studentProfile', fn ($profileQuery) => $profileQuery->where('academic_group_id', $group->id))
                                                        ->orWhere(function ($fallbackQuery) use ($group): void {
                                                            $fallbackQuery
                                                                ->where('academic_group_id', $group->id)
                                                                ->whereDoesntHave('studentProfile', fn ($profileQuery) => $profileQuery->whereNotNull('academic_group_id'));
                                                        });
                                                });
                                        });
                                });
                        });
                    }
                }
            })
            ->firstOrFail();
    }

    private function fileMetadata(ProposalFile $file): array
    {
        return [
            'id' => $file->id,
            'proposal_id' => $file->proposal_id,
            'original_name' => $file->original_name,
            'mime_type' => $file->mime_type,
            'file_size' => $file->file_size,
            'file_type' => $file->file_type,
            'created_at' => $file->created_at,
        ];
    }

    private function hasValidPdfContent(string|false $path): bool
    {
        if (! $path || ! is_file($path)) {
            return false;
        }

        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $header = file_get_contents($path, false, null, 0, 1024);

        return $mimeType === 'application/pdf'
            && is_string($header)
            && preg_match('/%PDF-[0-9][.][0-9]/', $header) === 1;
    }

    private function cleanOriginalName(string $name): string
    {
        $basename = basename(str_replace('\\', '/', $name));
        $clean = preg_replace('/[\x00-\x1F\x7F<>:"|?*]+/u', '_', trim($basename));
        $clean = is_string($clean) ? trim($clean, " .\t\n\r\0\x0B") : '';

        return mb_substr($clean !== '' ? $clean : 'document', 0, 255);
    }
}
