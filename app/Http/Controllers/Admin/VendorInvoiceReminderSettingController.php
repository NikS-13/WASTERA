<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\VendorInvoiceReminderSetting;
use App\Services\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class VendorInvoiceReminderSettingController extends Controller
{
    private const SETTING_ID = 1;

    public function edit(): View
    {
        return view('admin.vendor-invoice-reminders.edit', [
            'settings' => VendorInvoiceReminderSetting::query()->findOrFail(self::SETTING_ID),
        ]);
    }

    public function update(Request $request, AuditTrail $auditTrail): RedirectResponse
    {
        $data = $request->validate([
            'days_before_due' => ['required', 'integer', 'between:1,30'],
            'remind_on_due_date' => ['required', 'boolean'],
            'overdue_interval_days' => ['required', 'integer', 'between:1,30'],
        ], [
            'days_before_due.between' => 'Pengingat sebelum jatuh tempo harus antara 1 sampai 30 hari.',
            'overdue_interval_days.between' => 'Jarak pengingat keterlambatan harus antara 1 sampai 30 hari.',
        ]);

        DB::transaction(function () use ($data, $auditTrail): void {
            $settings = VendorInvoiceReminderSetting::query()
                ->lockForUpdate()
                ->findOrFail(self::SETTING_ID);
            $before = $settings->only(array_keys($data));
            $settings->update($data);

            $auditTrail->record('vendor_invoice_reminder_settings.updated', $settings, [
                'before' => $before,
                'after' => $settings->only(array_keys($data)),
            ]);
        });

        return redirect()
            ->route('admin.vendor-invoice-reminders.edit')
            ->with('status', 'Pengingat jatuh tempo invoice berhasil diperbarui.');
    }
}
