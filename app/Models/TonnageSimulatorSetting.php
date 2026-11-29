<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TonnageSimulatorSetting extends Model
{
    protected $fillable = [
        'page_heading',
        'page_description',
        'form_heading',
        'gross_label',
        'gross_help',
        'tare_label',
        'tare_help',
        'submit_label',
        'result_label',
        'result_prompt',
        'example',
        'disclaimer',
    ];
}
