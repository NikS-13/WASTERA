<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VendorInvoiceReminderSetting extends Model
{
    protected $fillable = [
        'days_before_due',
        'remind_on_due_date',
        'overdue_interval_days',
    ];

    protected function casts(): array
    {
        return [
            'days_before_due' => 'integer',
            'remind_on_due_date' => 'boolean',
            'overdue_interval_days' => 'integer',
        ];
    }
}
