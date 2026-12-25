<?php

namespace App\Services\Messaging;

use App\Models\MessageAttachment;
use Fiber;
use Illuminate\Support\Facades\DB;
use LogicException;
use PDO;
use RuntimeException;
use WeakMap;

/**
 * Internal persistence gate for attachment scan-status transitions.
 *
 * This service does not inspect file bytes or prove that a scan occurred. The enum is only an
 * allowlisted database state, not a scan attestation. Only a trusted server-side scanner integration
 * may call applyResult(); no production scanner integration currently exists, so this method must
 * never be wired to request input or exposed as a user-facing operation.
 *
 * @internal
 */
class MessageAttachmentScanService
{
    private const SQLITE_AUTH_FUNCTION = 'app_message_attachment_scan_authorized';

    private static ?WeakMap $sqliteScopes = null;

    /**
     * Persist a result supplied by a trusted server-side scanner integration.
     * The caller is responsible for producing the result; this method does not verify scan provenance.
     */
    public function applyResult(MessageAttachment|int $attachment, MessageAttachmentScanResult $result): MessageAttachment
    {
        $attachmentId = $attachment instanceof MessageAttachment
            ? (int) $attachment->getKey()
            : $attachment;

        $connection = DB::connection();
        if ($connection->getDriverName() !== 'sqlite') {
            throw new RuntimeException('Message attachment scan results are supported only on SQLite.');
        }

        return DB::transaction(function () use ($attachmentId, $result): MessageAttachment {
            $current = DB::table('message_attachments')->where('id', $attachmentId)->first();
            if ($current === null) {
                throw new LogicException('The message attachment does not exist.');
            }
            if ($current->scan_status !== 'pending') {
                throw new LogicException('A scan result can only be applied once to a pending attachment.');
            }

            $this->withSqliteAuthorization(function () use ($attachmentId, $result): void {
                $updated = DB::table('message_attachments')
                    ->where('id', $attachmentId)
                    ->where('scan_status', 'pending')
                    ->update([
                        'scan_status' => $result->value,
                        'updated_at' => now(),
                    ]);

                if ($updated !== 1) {
                    throw new LogicException('The attachment scan result could not be applied from its current state.');
                }
            });

            return MessageAttachment::query()->findOrFail($attachmentId);
        }, 3);
    }

    private function withSqliteAuthorization(callable $operation): mixed
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'sqlite') {
            throw new RuntimeException('Message attachment scan results are supported only on SQLite.');
        }

        $pdo = $connection->getPdo();
        $scope = self::scopeFor($pdo);
        $key = self::executionKey();
        $scope->depths[$key] = ($scope->depths[$key] ?? 0) + 1;

        try {
            return $operation();
        } finally {
            $remaining = ($scope->depths[$key] ?? 1) - 1;
            if ($remaining > 0) {
                $scope->depths[$key] = $remaining;
            } else {
                unset($scope->depths[$key]);
            }
        }
    }

    private static function scopeFor(PDO $pdo): object
    {
        self::$sqliteScopes ??= new WeakMap();
        if (isset(self::$sqliteScopes[$pdo])) {
            return self::$sqliteScopes[$pdo];
        }

        $scope = (object) ['depths' => []];
        $registered = $pdo->sqliteCreateFunction(
            self::SQLITE_AUTH_FUNCTION,
            static fn (): int => isset($scope->depths[self::executionKey()]) ? 1 : 0,
            0,
        );

        if (!$registered) {
            throw new RuntimeException('Could not register the SQLite attachment scan authorization function.');
        }

        self::$sqliteScopes[$pdo] = $scope;

        return $scope;
    }

    private static function executionKey(): string
    {
        $fiber = Fiber::getCurrent();

        return $fiber === null ? 'main' : 'fiber:'.spl_object_id($fiber);
    }
}
