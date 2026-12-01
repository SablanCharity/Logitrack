<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class AdminNotificationController extends Controller
{
    public function index(): View
    {
        return view('admin.notifications.index', [
            'notifications' => auth()->user()->notifications()->latest()->paginate(25),
            'unreadCount' => auth()->user()->unreadNotifications()->count(),
        ]);
    }

    public function markRead(string $notification): RedirectResponse
    {
        $notification = auth()->user()->notifications()->whereKey($notification)->firstOrFail();
        $notification->markAsRead();

        return back();
    }

    public function markAllRead(): RedirectResponse
    {
        auth()->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('success', 'All notifications marked as read.');
    }
}
