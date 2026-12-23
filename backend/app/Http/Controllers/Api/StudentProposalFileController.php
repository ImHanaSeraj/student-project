<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicGroup;
use App\Models\Proposal;
use App\Models\ProposalFile;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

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
            'file' => [
                'bail',
                'required',
                'file',
                'extensions:pdf,doc,docx,odt,rtf,jpg,jpeg,png',
                'max:20480',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! $value instanceof UploadedFile || ! $this->hasValidUploadContent($value)) {
                        $fail('محتوای واقعی فایل با قالب و پسوند اعلام‌شده مطابقت ندارد.');
                    }
                },
            ],
            'file_type' => ['nullable', Rule::in(['proposal_document', 'attachment', 'other'])],
        ], [
            'file.required' => 'انتخاب فایل الزامی است.',
            'file.extensions' => 'پسوند فایل مجاز نیست؛ PDF، Word، ODT، RTF و تصویر قابل بارگذاری است.',
            'file.max' => 'حداکثر اندازه فایل ۲۰ مگابایت است.',
        ]);

        $uploaded = $validated['file'];

        $diskName = config('filesystems.default');
        $diskVisibility = config('filesystems.disks.'.$diskName.'.visibility');
        abort_if($diskName === 'public' || $diskVisibility === 'public', 500, 'فضای ذخیره‌سازی فایل‌های پروپوزال باید خصوصی باشد.');
        $directory = 'proposals/'.$proposal->id;
        $storedExtension = strtolower($uploaded->getClientOriginalExtension());
        $storedName = Str::uuid()->toString().'.'.$storedExtension;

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

    private function hasValidUploadContent(UploadedFile $file): bool
    {
        $path = $file->getRealPath();
        if (! $path || ! is_file($path)) {
            return false;
        }

        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        $header = file_get_contents($path, false, null, 0, 1024);
        if (! is_string($mimeType) || ! is_string($header)) {
            return false;
        }

        $extension = strtolower($file->getClientOriginalExtension());

        return match ($extension) {
            'pdf' => $mimeType === 'application/pdf'
                && preg_match('/%PDF-[0-9][.][0-9]/', $header) === 1,
            'doc' => $this->hasLegacyWordContent($path, $mimeType),
            'docx' => $this->isZipOfficeMime($mimeType)
                && $this->hasOpenXmlPackage($path),
            'odt' => $this->isZipOfficeMime($mimeType)
                && $this->hasOpenDocumentPackage($path),
            'rtf' => in_array($mimeType, ['text/rtf', 'application/rtf', 'text/plain'], true)
                && $this->hasValidRtfContent($path),
            'jpg', 'jpeg' => $mimeType === 'image/jpeg'
                && str_starts_with($header, "\xFF\xD8\xFF")
                && $this->hasValidRasterImage($path, IMAGETYPE_JPEG),
            'png' => $mimeType === 'image/png'
                && str_starts_with($header, "\x89PNG\r\n\x1A\n")
                && $this->hasValidRasterImage($path, IMAGETYPE_PNG),
            default => false,
        };
    }

    private function isZipOfficeMime(string $mimeType): bool
    {
        return in_array($mimeType, [
            'application/zip',
            'application/x-zip',
            'application/x-zip-compressed',
            'application/octet-stream',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.oasis.opendocument.text',
        ], true);
    }

    private function hasOpenXmlPackage(string $path): bool
    {
        if (! class_exists(\ZipArchive::class)) {
            return false;
        }

        $archive = new \ZipArchive();
        if ($archive->open($path) !== true) {
            return false;
        }

        try {
            $contentTypes = $this->readZipEntryBounded($archive, '[Content_Types].xml', 1048576);
            $document = $this->readZipEntryBounded($archive, 'word/document.xml', 5242880);

            return is_string($contentTypes)
                && str_contains($contentTypes, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml')
                && is_string($document)
                && str_contains($document, '<w:document');
        } finally {
            $archive->close();
        }
    }

    private function readZipEntryBounded(\ZipArchive $archive, string $name, int $maximumBytes): string|false
    {
        $index = $archive->locateName($name);
        if ($index === false) {
            return false;
        }

        $stats = $archive->statIndex($index);
        if (! is_array($stats) || ! isset($stats['size']) || $stats['size'] > $maximumBytes) {
            return false;
        }

        return $archive->getFromIndex($index);
    }

    private function hasOpenDocumentPackage(string $path): bool
    {
        if (! class_exists(\ZipArchive::class)) {
            return false;
        }

        $archive = new \ZipArchive();
        if ($archive->open($path) !== true) {
            return false;
        }

        try {
            return $this->readZipEntryBounded($archive, 'mimetype', 128) === 'application/vnd.oasis.opendocument.text'
                && is_string($this->readZipEntryBounded($archive, 'content.xml', 10485760));
        } finally {
            $archive->close();
        }
    }

    private function hasValidRasterImage(string $path, int $expectedType): bool
    {
        $imageInfo = @getimagesize($path);

        return is_array($imageInfo)
            && ($imageInfo[2] ?? null) === $expectedType
            && ($imageInfo[0] ?? 0) > 0
            && ($imageInfo[1] ?? 0) > 0;
    }

    private function hasLegacyWordContent(string $path, string $mimeType): bool
    {
        if (! in_array($mimeType, [
            'application/x-ole-storage',
            'application/x-cfb',
            'application/CDFV2',
            'application/vnd.ms-office',
            'application/msword',
            'application/octet-stream',
        ], true)) {
            return false;
        }

        $contents = file_get_contents($path);
        if (! is_string($contents)
            || strlen($contents) < 1536
            || ! str_starts_with($contents, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")
            || substr($contents, 30, 2) !== "\x09\x00"
            || substr($contents, 28, 2) !== "\xFE\xFF"
        ) {
            return false;
        }

        $firstDirectorySector = unpack('V', substr($contents, 48, 4))[1] ?? 0xFFFFFFFE;
        $sectorOffset = 512 + ($firstDirectorySector * 512);
        if ($firstDirectorySector > 0xFFFFFFFA || $sectorOffset + 512 > strlen($contents)) {
            return false;
        }

        $directory = substr($contents, $sectorOffset, 512);
        // CFB directory names are UTF-16LE. Keep this fixed ASCII stream name
        // inline rather than depending on the optional iconv extension.
        $wordDocumentName = "W\0o\0r\0d\0D\0o\0c\0u\0m\0e\0n\0t\0\0\0";

        for ($offset = 0; $offset + 128 <= strlen($directory); $offset += 128) {
            $nameLength = unpack('v', substr($directory, $offset + 64, 2))[1] ?? 0;
            if ($nameLength !== strlen($wordDocumentName)
                || substr($directory, $offset, $nameLength) !== $wordDocumentName
                || ord($directory[$offset + 66]) !== 2
            ) {
                continue;
            }

            $startSector = unpack('V', substr($directory, $offset + 116, 4))[1] ?? 0xFFFFFFFE;
            $streamSize = unpack('V', substr($directory, $offset + 120, 4))[1] ?? 0;

            $streamOffset = 512 + ($startSector * 512);
            if ($startSector > 0xFFFFFFFA
                || $streamSize < 4
                || $streamOffset + min($streamSize, 4) > strlen($contents)
            ) {
                return false;
            }

            $wordIdentifier = unpack('v', substr($contents, $streamOffset, 2))[1] ?? 0;
            $wordVersion = unpack('v', substr($contents, $streamOffset + 2, 2))[1] ?? 0;

            return $wordIdentifier === 0xA5EC
                && in_array($wordVersion, [0x00C1, 0x00D9, 0x0101, 0x010C, 0x0112], true);
        }

        return false;
    }

    private function hasValidRtfContent(string $path): bool
    {
        $content = file_get_contents($path);
        if (! is_string($content)) {
            return false;
        }

        $content = ltrim($content, "\xEF\xBB\xBF\t\n\r\0\x0B ");
        if (! preg_match('/^\{\\\\rtf[0-9]+/', $content, $headerMatch)) {
            return false;
        }
        $headerLength = strlen($headerMatch[0]);
        if (($content[$headerLength] ?? '') !== "\\") {
            return false;
        }

        $depth = 0;
        $length = strlen($content);
        for ($index = 0; $index < $length; $index++) {
            $character = $content[$index];
            if ($character === '{') {
                $depth++;
            } elseif ($character === '}') {
                if (--$depth < 0) {
                    return false;
                }
            } elseif ($character === "\\") {
                $next = $content[$index + 1] ?? '';
                if ($next === "'" && ctype_xdigit(substr($content, $index + 2, 2))) {
                    $index += 3;
                } elseif ($next === '\\' || $next === '{' || $next === '}') {
                    $index++;
                } elseif (ctype_alpha($next)) {
                    $commandStart = $index + 1;
                    while ($index + 1 < $length && ctype_alpha($content[$index + 1])) {
                        $index++;
                    }
                    $command = substr($content, $commandStart, $index - $commandStart + 1);
                    if ($command === 'bin') {
                        if (! preg_match('/-?\d+/', substr($content, $index + 1), $match)) {
                            return false;
                        }
                        $index += strlen($match[0]);
                        $binaryLength = (int) $match[0];
                        if ($binaryLength < 0 || $index + $binaryLength >= $length) {
                            return false;
                        }
                        $index += $binaryLength;
                    }
                }
            }
        }

        return $depth === 0 && str_ends_with(rtrim($content), '}');
    }

    private function cleanOriginalName(string $name): string
    {
        $basename = basename(str_replace('\\', '/', $name));
        $clean = preg_replace('/[\x00-\x1F\x7F<>:"|?*]+/u', '_', trim($basename));
        $clean = is_string($clean) ? trim($clean, " .\t\n\r\0\x0B") : '';

        return mb_substr($clean !== '' ? $clean : 'document', 0, 255);
    }
}
