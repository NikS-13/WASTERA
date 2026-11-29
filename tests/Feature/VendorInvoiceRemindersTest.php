<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorInvoice;
use App\Models\VendorInvoiceReminderSetting;
use App\Notifications\VendorInvoiceDueReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class VendorInvoiceRemindersTest extends TestCase
{
    use RefreshDatabase;

    public function test_due_invoice_sends_one_internal_reminder_to_authorized_operational_staff_and_supervisors(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-19 09:00:00', 'Asia/Jakarta'));
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $supervisor = User::factory()->create([
            'role' => Role::Supervisor,
            'is_active' => true,
        ]);
        $weighingOfficer = User::factory()->create([
            'role' => Role::Weighing,
            'is_active' => true,
        ]);
        $invoice = $this->createInvoice($operator, Carbon::now('Asia/Jakarta')->addDays(3)->toDateString());

        Artisan::call('vendor-invoices:send-due-reminders');
        Artisan::call('vendor-invoices:send-due-reminders');

        $this->assertSame(1, $operator->notifications()->where('type', VendorInvoiceDueReminder::class)->count());
        $this->assertSame(1, $supervisor->notifications()->where('type', VendorInvoiceDueReminder::class)->count());
        $this->assertSame(0, $weighingOfficer->notifications()->where('type', VendorInvoiceDueReminder::class)->count());
        $this->assertDatabaseHas('vendor_invoice_reminder_deliveries', [
            'vendor_invoice_id' => $invoice->id,
            'reminder_key' => 'before_due:'.$invoice->due_date->toDateString(),
        ]);

        $this->actingAs($operator, 'web')
            ->get(route('invoices.reminders.index'))
            ->assertOk()
            ->assertSee('Pengingat Jatuh Tempo')
            ->assertSee('(1)')
            ->assertSee('Invoice segera jatuh tempo')
            ->assertSee('Rp 1.250.000,00');

        $notification = $operator->notifications()->where('type', VendorInvoiceDueReminder::class)->firstOrFail();
        $this->patch(route('invoices.reminders.read', $notification->id))
            ->assertRedirect()
            ->assertSessionHas('status');
        $this->assertNotNull($notification->fresh()->read_at);

        Carbon::setTestNow();
    }

    public function test_workspace_sidebar_shows_zero_unread_invoice_reminders(): void
    {
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);

        $this->actingAs($operator, 'web')
            ->get(route('invoices.reminders.index'))
            ->assertOk()
            ->assertSee('Pengingat Jatuh Tempo')
            ->assertSee('(0)');
    }

    public function test_reminders_are_suppressed_when_invoice_is_paid_and_use_adjustable_settings(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-19 09:00:00', 'Asia/Jakarta'));
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $invoice = $this->createInvoice($operator, Carbon::now('Asia/Jakarta')->addDays(5)->toDateString());
        VendorInvoiceReminderSetting::query()->findOrFail(1)->update([
            'days_before_due' => 5,
            'remind_on_due_date' => false,
            'overdue_interval_days' => 2,
        ]);

        Artisan::call('vendor-invoices:send-due-reminders');
        $this->assertSame(1, $operator->notifications()->where('type', VendorInvoiceDueReminder::class)->count());

        $invoice->payments()->create([
            'amount' => '1250000.00',
            'status' => 'paid',
            'paid_at' => today(),
            'recorded_by' => $operator->id,
        ]);
        Carbon::setTestNow(Carbon::now('Asia/Jakarta')->addDays(2));
        Artisan::call('vendor-invoices:send-due-reminders');

        $this->assertSame(1, $operator->notifications()->where('type', VendorInvoiceDueReminder::class)->count());
        $this->assertSame('0.00', $invoice->refresh()->outstanding_amount);

        Carbon::setTestNow();
    }

    public function test_due_today_and_weekly_overdue_reminders_use_the_configured_schedule(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-19 09:00:00', 'Asia/Jakarta'));
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $dueTodayInvoice = $this->createInvoice($operator, Carbon::now('Asia/Jakarta')->toDateString());
        $overdueInvoice = $this->createInvoice(
            $operator,
            Carbon::now('Asia/Jakarta')->subDays(7)->toDateString(),
        );

        Artisan::call('vendor-invoices:send-due-reminders');

        $this->assertDatabaseHas('vendor_invoice_reminder_deliveries', [
            'vendor_invoice_id' => $dueTodayInvoice->id,
            'reminder_key' => 'due_today:'.$dueTodayInvoice->due_date->toDateString(),
        ]);
        $this->assertDatabaseHas('vendor_invoice_reminder_deliveries', [
            'vendor_invoice_id' => $overdueInvoice->id,
            'reminder_key' => 'overdue:7',
        ]);

        $this->actingAs($operator, 'web')
            ->get(route('invoices.reminders.index'))
            ->assertOk()
            ->assertSee('Invoice jatuh tempo hari ini')
            ->assertSee('Invoice melewati jatuh tempo');

        Carbon::setTestNow();
    }

    public function test_admin_can_change_invoice_reminder_schedule(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
        ]);

        $this->actingAs($administrator, 'admin')
            ->get(route('admin.vendor-invoice-reminders.edit'))
            ->assertOk()
            ->assertSee('Pengingat jatuh tempo invoice')
            ->assertSee('name="days_before_due"', false)
            ->assertSee('class="invoice-reminder-checkbox"', false)
            ->assertSee('type="checkbox"', false);

        $this->put(route('admin.vendor-invoice-reminders.update'), [
            'days_before_due' => '5',
            'remind_on_due_date' => '0',
            'overdue_interval_days' => '2',
        ])->assertRedirect(route('admin.vendor-invoice-reminders.edit'));

        $this->assertDatabaseHas('vendor_invoice_reminder_settings', [
            'id' => 1,
            'days_before_due' => 5,
            'remind_on_due_date' => false,
            'overdue_interval_days' => 2,
        ]);
    }

    private function createInvoice(User $operator, string $dueDate): VendorInvoice
    {
        $vendor = Vendor::create([
            'name' => 'Vendor Pengingat Uji',
            'is_active' => true,
        ]);

        return VendorInvoice::create([
            'vendor_id' => $vendor->id,
            'invoice_number' => 'INV-REMINDER-'.$operator->id.'-'.$dueDate,
            'invoice_date' => today(),
            'due_date' => $dueDate,
            'total_amount' => '1250000.00',
            'status' => 'awaiting_payment',
            'recorded_by' => $operator->id,
        ]);
    }
}
