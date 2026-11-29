<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use App\Models\VendorInvoice;
use App\Models\VendorInvoiceReminderSetting;
use App\Notifications\VendorInvoiceDueReminder;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class SendVendorInvoiceDueReminders extends Command
{
    protected $signature = 'vendor-invoices:send-due-reminders';

    protected $description = 'Send internal reminders for vendor invoices approaching or past their due date.';

    public function handle(): int
    {
        $settings = VendorInvoiceReminderSetting::query()->findOrFail(1);
        $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
        $recipients = User::query()
            ->where('is_active', true)
            ->whereIn('role', [Role::Operational->value, Role::Supervisor->value])
            ->get()
            ->filter(fn (User $user): bool => $user->hasPermission('invoices.manage') || $user->hasPermission('invoices.reports'));

        if ($recipients->isEmpty()) {
            $this->info('No active invoice operators or supervisors can receive reminders.');

            return self::SUCCESS;
        }

        VendorInvoice::query()
            ->whereNotNull('due_date')
            ->whereNotNull('total_amount')
            ->where('status', '!=', 'cancelled')
            ->with(['vendor', 'payments'])
            ->chunkById(100, function ($invoices) use ($recipients, $settings, $today): void {
                foreach ($invoices as $invoice) {
                    if ($invoice->outstanding_amount === null || (float) $invoice->outstanding_amount <= 0) {
                        continue;
                    }

                    $dueDate = CarbonImmutable::parse($invoice->due_date->toDateString(), 'Asia/Jakarta');
                    $daysUntilDue = (int) $today->diffInDays($dueDate, false);
                    $reminder = match (true) {
                        $daysUntilDue === $settings->days_before_due => [
                            'key' => 'before_due:'.$dueDate->toDateString(),
                            'type' => 'before_due',
                            'days' => $daysUntilDue,
                        ],
                        $daysUntilDue === 0 && $settings->remind_on_due_date => [
                            'key' => 'due_today:'.$dueDate->toDateString(),
                            'type' => 'due_today',
                            'days' => 0,
                        ],
                        $daysUntilDue < 0 && abs($daysUntilDue) % $settings->overdue_interval_days === 0 => [
                            'key' => 'overdue:'.abs($daysUntilDue),
                            'type' => 'overdue',
                            'days' => abs($daysUntilDue),
                        ],
                        default => null,
                    };

                    if ($reminder === null) {
                        continue;
                    }

                    DB::transaction(function () use ($invoice, $recipients, $reminder, $today): void {
                        $inserted = DB::table('vendor_invoice_reminder_deliveries')->insertOrIgnore([
                            'vendor_invoice_id' => $invoice->getKey(),
                            'reminder_key' => $reminder['key'],
                            'reminder_date' => $today->toDateString(),
                            'notified_at' => now(),
                        ]);

                        if ($inserted === 1) {
                            Notification::send(
                                $recipients,
                                new VendorInvoiceDueReminder($invoice, $reminder['type'], $reminder['days']),
                            );
                        }
                    });
                }
            });

        $this->info('Vendor invoice reminders processed.');

        return self::SUCCESS;
    }
}
