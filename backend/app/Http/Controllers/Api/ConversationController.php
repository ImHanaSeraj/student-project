<?php

namespace App\Http\Controllers\Api;

use App\Models\Conversation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConversationController
{
    /** List only conversations for which the authenticated account is a real member. */
    public function index(Request $request): JsonResponse
    {
        $conversations = Conversation::query()
            ->whereHas('members', fn ($query) => $query->where('user_id', $request->user()->getKey()))
            ->orderByDesc('opened_at')
            ->orderByDesc('id')
            ->get(['public_id', 'status', 'opened_at', 'closed_at']);

        return response()->json([
            'data' => $conversations->map(fn (Conversation $conversation): array => $this->publicFields($conversation)),
        ]);
    }

    /** A non-member receives the same not-found response as an unknown public id. */
    public function show(Request $request, string $conversation): JsonResponse
    {
        $item = Conversation::query()
            ->where('public_id', $conversation)
            ->whereHas('members', fn ($query) => $query->where('user_id', $request->user()->getKey()))
            ->firstOrFail(['public_id', 'status', 'opened_at', 'closed_at']);

        return response()->json(['data' => $this->publicFields($item)]);
    }

    private function publicFields(Conversation $conversation): array
    {
        return [
            'id' => $conversation->public_id,
            'status' => $conversation->status,
            'opened_at' => $conversation->opened_at?->toISOString(),
            'closed_at' => $conversation->closed_at?->toISOString(),
        ];
    }
}
