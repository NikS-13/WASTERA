<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TonnageSimulatorSetting;
use App\Services\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TonnageSimulatorSettingController extends Controller
{
    private const SETTING_ID = 1;

    public function edit(): View
    {
        return view('admin.digital-education.simulator.edit', [
            'settings' => TonnageSimulatorSetting::query()->findOrFail(self::SETTING_ID),
        ]);
    }

    public function update(Request $request, AuditTrail $auditTrail): RedirectResponse
    {
        $data = $request->validate([
            'page_heading' => ['required', 'string', 'max:180'],
            'page_description' => ['required', 'string', 'max:2000'],
            'form_heading' => ['required', 'string', 'max:180'],
            'gross_label' => ['required', 'string', 'max:80'],
            'gross_help' => ['required', 'string', 'max:255'],
            'tare_label' => ['required', 'string', 'max:80'],
            'tare_help' => ['required', 'string', 'max:255'],
            'submit_label' => ['required', 'string', 'max:80'],
            'result_label' => ['required', 'string', 'max:80'],
            'result_prompt' => ['required', 'string', 'max:255'],
            'example' => ['required', 'string', 'max:1000'],
            'disclaimer' => ['required', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($data, $auditTrail): void {
            $settings = TonnageSimulatorSetting::query()
                ->lockForUpdate()
                ->findOrFail(self::SETTING_ID);
            $settings->update($data);
            $auditTrail->record('tonnage_simulator_settings.updated', $settings, [
                'page_heading' => $settings->page_heading,
            ]);
        });

        return redirect()
            ->route('admin.digital-education.simulator.edit')
            ->with('status', 'Pengaturan simulasi tonase berhasil diperbarui.');
    }
}
