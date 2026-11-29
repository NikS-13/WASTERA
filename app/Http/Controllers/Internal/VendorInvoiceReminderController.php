<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Notifications\VendorInvoiceDueReminder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VendorInvoiceReminderController extends Controller
{
    public function index(Request $request): View
    {
        return view('workspace.invoices.reminders', [
            'notifications' => $request->user()
                ->notifications()
                ->where('type', VendorInvoiceDueReminder::class)
                ->latest()
                ->paginate(20),
        ]);
    }

    public function markAsRead(Request $request, string $notificationId): RedirectResponse
    {
        $notification = $request->user()
            ->notifications()
            ->whereKey($notificationId)
            ->where('type', VendorInvoiceDueReminder::class)
            ->firstOrFail();

        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        return back()->with('status', 'Pengingat berhasil ditandai sudah dibaca.');
    }
}
