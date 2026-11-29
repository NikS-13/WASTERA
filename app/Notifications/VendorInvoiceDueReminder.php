<?php

namespace App\Notifications;

use App\Models\VendorInvoice;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class VendorInvoiceDueReminder extends Notification
{
    use Queueable;

    public function __construct(
        public VendorInvoice $invoice,
        public string $reminderType,
        public int $dayCount,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, int|string>
     */
    public function toDatabase(object $notifiable): array
    {
        $this->invoice->loadMissing('vendor');
        $outstandingAmount = (float) $this->invoice->outstanding_amount;
        $formattedAmount = 'Rp '.number_format($outstandingAmount, 2, ',', '.');
        $invoiceNumber = $this->invoice->invoice_number ?: 'Invoice #'.$this->invoice->getKey();
        $dueDate = $this->invoice->due_date?->format('d M Y') ?? '—';

        [$title, $message] = match ($this->reminderType) {
            'before_due' => [
                'Invoice segera jatuh tempo',
                "{$invoiceNumber} dari {$this->invoice->vendor->name} jatuh tempo dalam {$this->dayCount} hari. Sisa tagihan {$formattedAmount}.",
            ],
            'due_today' => [
                'Invoice jatuh tempo hari ini',
                "{$invoiceNumber} dari {$this->invoice->vendor->name} jatuh tempo hari ini ({$dueDate}). Sisa tagihan {$formattedAmount}.",
            ],
            default => [
                'Invoice melewati jatuh tempo',
                "{$invoiceNumber} dari {$this->invoice->vendor->name} terlambat {$this->dayCount} hari. Sisa tagihan {$formattedAmount}.",
            ],
        };

        return [
            'vendor_invoice_id' => $this->invoice->getKey(),
            'invoice_number' => $invoiceNumber,
            'vendor_name' => $this->invoice->vendor->name,
            'due_date' => $dueDate,
            'outstanding_amount' => $formattedAmount,
            'reminder_type' => $this->reminderType,
            'title' => $title,
            'message' => $message,
            'url' => route('reports.invoices.index', ['vendor_id' => $this->invoice->vendor_id]),
        ];
    }
}
