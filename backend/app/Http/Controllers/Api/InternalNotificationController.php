<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\InternalNotification;
use Illuminate\Http\Request;

class InternalNotificationController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $notifications = InternalNotification::query()
            ->where('recipient_id', $user->id)
            ->latest('created_at')->latest('id')->limit(50)->get();

        return response()->json([
            'success' => true,
            'unread_count' => InternalNotification::query()->where('recipient_id', $user->id)->whereNull('read_at')->count(),
            'notifications' => $notifications,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function markRead(Request $request, int $id)
    {
        $notification = InternalNotification::query()
            ->where('recipient_id', $request->user()->id)
            ->whereKey($id)->firstOrFail();
        $notification->read_at ??= now();
        $notification->save();

        return response()->json(['success' => true, 'notification' => $notification]);
    }
}
