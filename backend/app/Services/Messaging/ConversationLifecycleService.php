<?php

namespace App\Services\Messaging;

use App\Models\Conversation;
use App\Models\ConversationMember;
use App\Models\Proposal;
use App\Models\RelationshipInstance;
use DateTimeInterface;
use Fiber;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use PDO;
use RuntimeException;
use WeakMap;

/**
 * The application entry point for Conversation lifecycle writes. SQLite
 * triggers require a connection-local, fiber-local capability held only for
 * the protected statements. The capability is always cleared in finally.
 */
class ConversationLifecycleService
{
    private const SQLITE_AUTH_FUNCTION = 'app_conversation_lifecycle_authorized';

    private static ?WeakMap $sqliteScopes = null;

    public function __construct(private readonly RelationshipResolver $resolver)
    {
    }

    /** Ensure one conversation exists for this current relationship episode. */
    public function createForRelationship(RelationshipInstance|int $relationship): Conversation
    {
        $relationshipId = $relationship instanceof RelationshipInstance
            ? (int) $relationship->getKey()
            : $relationship;

        $publicId = (string) Str::uuid();

        try {
            return DB::transaction(function () use ($relationshipId, $publicId): Conversation {
                $instance = RelationshipInstance::query()->findOrFail($relationshipId);
                $proposal = Proposal::query()
                    ->whereKey($instance->proposal_id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $instance = RelationshipInstance::query()
                    ->whereKey($relationshipId)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->assertRelationshipCurrentlyValid($instance, $proposal);

                $existing = Conversation::query()
                    ->where('relationship_instance_id', $relationshipId)
                    ->lockForUpdate()
                    ->first();
                if ($existing) {
                    return $existing;
                }

                return $this->withSqliteAuthorization(function () use ($instance, $publicId): Conversation {
                    $now = now();
                    $conversation = Conversation::query()->create([
                        'public_id' => $publicId,
                        'relationship_instance_id' => $instance->id,
                        'status' => Conversation::STATUS_PROVISIONING,
                    ]);

                    ConversationMember::query()->create([
                        'conversation_id' => $conversation->id,
                        'slot' => 1,
                        'user_id' => $instance->participant_low_id,
                        'joined_at' => $now,
                    ]);
                    ConversationMember::query()->create([
                        'conversation_id' => $conversation->id,
                        'slot' => 2,
                        'user_id' => $instance->participant_high_id,
                        'joined_at' => $now,
                    ]);

                    $this->openProvisionedRow((int) $conversation->id);

                    return Conversation::query()->findOrFail($conversation->id);
                });
            }, 3);
        } catch (QueryException $exception) {
            if (!$this->isRelationshipConversationUniqueConflict($exception, $relationshipId, $publicId)) {
                throw $exception;
            }

            // The unique relationship-instance index is the final race guard. If a
            // concurrent lifecycle request committed first, return that winner.
            $existing = Conversation::query()
                ->where('relationship_instance_id', $relationshipId)
                ->first();
            if ($existing) {
                return $existing;
            }

            throw $exception;
        }
    }

    private function isRelationshipConversationUniqueConflict(
        QueryException $exception,
        int $relationshipId,
        string $attemptedPublicId,
    ): bool {
        $message = strtolower($exception->getMessage());
        if (
            str_contains($message, 'conversations.relationship_instance_id')
            || str_contains($message, 'conversations_relationship_instance_unique')
        ) {
            return true;
        }

        // SQLite's BEFORE INSERT guard uses one generic message for a duplicate
        // relationship id, a public id, or an explicit primary key. Only classify
        // that guard as an idempotency race when a committed row for this episode
        // exists and the attempted public id itself was not the conflicting value.
        if (!str_contains($message, 'conversation identity/history cannot be replaced')) {
            return false;
        }

        return Conversation::query()
                ->where('relationship_instance_id', $relationshipId)
                ->exists()
            && !Conversation::query()->where('public_id', $attemptedPublicId)->exists();
    }

    /** Open an already-provisioned conversation through the authorized service path. */
    public function openProvisionedConversation(Conversation|int $conversation): Conversation
    {
        $conversationId = $conversation instanceof Conversation
            ? (int) $conversation->getKey()
            : $conversation;

        return DB::transaction(function () use ($conversationId): Conversation {
            // Read only to establish the lock order used by lifecycle creation: Proposal,
            // RelationshipInstance, then Conversation. The identity is immutable once linked.
            $conversationReference = Conversation::query()->whereKey($conversationId)->firstOrFail();
            $relationshipReference = RelationshipInstance::query()
                ->whereKey($conversationReference->relationship_instance_id)
                ->firstOrFail();
            $proposal = Proposal::query()
                ->whereKey($relationshipReference->proposal_id)
                ->lockForUpdate()
                ->firstOrFail();
            $instance = RelationshipInstance::query()
                ->whereKey($relationshipReference->id)
                ->lockForUpdate()
                ->firstOrFail();
            $locked = Conversation::query()->whereKey($conversationId)->lockForUpdate()->firstOrFail();

            if ((int) $locked->relationship_instance_id !== (int) $instance->id) {
                throw new LogicException('The conversation relationship changed while opening.');
            }
            if ($locked->status !== Conversation::STATUS_PROVISIONING) {
                throw new LogicException('Only a provisioning conversation can be opened.');
            }

            $this->assertRelationshipCurrentlyValid($instance, $proposal);
            $this->withSqliteAuthorization(fn () => $this->openProvisionedRow($conversationId));

            return Conversation::query()->findOrFail($conversationId);
        }, 3);
    }

    public function closeConversation(
        Conversation|int $conversation,
        DateTimeInterface $closedAt,
        string $closeReason,
    ): Conversation {
        $conversationId = $conversation instanceof Conversation
            ? (int) $conversation->getKey()
            : $conversation;
        $closeReason = trim($closeReason);
        if ($closeReason === '') {
            throw new LogicException('Closing a conversation requires a non-empty reason.');
        }

        return DB::transaction(function () use ($conversationId, $closedAt, $closeReason): Conversation {
            $locked = Conversation::query()->whereKey($conversationId)->lockForUpdate()->firstOrFail();
            if (!in_array($locked->status, [Conversation::STATUS_PROVISIONING, Conversation::STATUS_OPEN], true)) {
                throw new LogicException('Only a provisioning or open conversation can be closed.');
            }

            $this->closeLockedConversation($locked, $closedAt, $closeReason);

            return Conversation::query()->findOrFail($conversationId);
        }, 3);
    }

    /** Close the linked conversation and relationship instance atomically. */
    public function endRelationshipInstance(
        RelationshipInstance|int $relationship,
        DateTimeInterface $endedAt,
        string $endReason,
    ): RelationshipInstance {
        $relationshipId = $relationship instanceof RelationshipInstance
            ? (int) $relationship->getKey()
            : $relationship;
        $endReason = trim($endReason);
        if ($endReason === '') {
            throw new LogicException('Ending a relationship instance requires a non-empty reason.');
        }

        return DB::transaction(function () use ($relationshipId, $endedAt, $endReason): RelationshipInstance {
            $instance = RelationshipInstance::query()
                ->whereKey($relationshipId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($instance->ended_at !== null) {
                throw new LogicException('A relationship instance can only be ended once.');
            }

            $conversation = Conversation::query()
                ->where('relationship_instance_id', $instance->id)
                ->lockForUpdate()
                ->first();

            if ($conversation && in_array(
                $conversation->status,
                [Conversation::STATUS_PROVISIONING, Conversation::STATUS_OPEN],
                true,
            )) {
                $this->closeLockedConversation($conversation, $endedAt, $endReason);
            } elseif ($conversation && $conversation->status !== Conversation::STATUS_CLOSED) {
                throw new LogicException('The linked conversation has an invalid lifecycle state.');
            }

            $this->withSqliteAuthorization(function () use ($instance, $endedAt, $endReason): void {
                $instance->ended_at = $endedAt;
                $instance->end_reason = $endReason;
                $instance->save();
            });

            return RelationshipInstance::query()->findOrFail($instance->id);
        }, 3);
    }

    private function assertRelationshipCurrentlyValid(
        RelationshipInstance $instance,
        Proposal $proposal,
    ): void {
        if (
            (int) $instance->proposal_id !== (int) $proposal->getKey()
            || !$instance->isOpen()
            || !in_array($instance->relationship_type, RelationshipInstance::RELATIONSHIP_TYPES, true)
            || (int) $instance->participant_low_id >= (int) $instance->participant_high_id
        ) {
            throw new LogicException('A conversation requires a current, open, allowed relationship instance.');
        }

        $current = $this->resolver->resolveForProposal($proposal)[$instance->source_key] ?? null;
        if (
            !$current
            || $current['relationship_type'] !== $instance->relationship_type
            || (int) $current['participant_low_id'] !== (int) $instance->participant_low_id
            || (int) $current['participant_high_id'] !== (int) $instance->participant_high_id
        ) {
            throw new LogicException('The relationship instance is no longer valid for a new conversation.');
        }
    }

    private function openProvisionedRow(int $conversationId): void
    {
        $updated = DB::table('conversations')
            ->where('id', $conversationId)
            ->where('status', Conversation::STATUS_PROVISIONING)
            ->update([
                'status' => Conversation::STATUS_OPEN,
                'opened_at' => DB::raw('CURRENT_TIMESTAMP'),
                'updated_at' => DB::raw('CURRENT_TIMESTAMP'),
            ]);

        if ($updated !== 1) {
            throw new LogicException('The conversation could not be opened from its current state.');
        }
    }

    private function closeLockedConversation(
        Conversation $conversation,
        DateTimeInterface $closedAt,
        string $closeReason,
    ): void {
        $this->withSqliteAuthorization(function () use ($conversation, $closedAt, $closeReason): void {
            $updated = DB::table('conversations')
                ->where('id', $conversation->id)
                ->whereIn('status', [Conversation::STATUS_PROVISIONING, Conversation::STATUS_OPEN])
                ->update([
                    'status' => Conversation::STATUS_CLOSED,
                    'closed_at' => $closedAt,
                    'close_reason' => $closeReason,
                    'updated_at' => now(),
                ]);

            if ($updated !== 1) {
                throw new LogicException('The conversation could not be closed from its current state.');
            }
        });
    }

    private function withSqliteAuthorization(callable $operation): mixed
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'sqlite') {
            throw new RuntimeException('Internal messaging lifecycle writes are supported only on SQLite.');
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
            throw new RuntimeException('Could not register the SQLite lifecycle authorization function.');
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
