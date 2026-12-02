<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\TransportCompanySetting;
use App\Services\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TransportCompanySettingController extends Controller
{
    public function edit(): View
    {
        $settings = TransportCompanySetting::query()->firstOrFail();

        return view('admin.transport-company-settings.edit', [
            'settings' => $settings->load('originCompany'),
            'companies' => Company::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, AuditTrail $auditTrail): RedirectResponse
    {
        $data = $request->validate([
            'origin_company_id' => [
                'required',
                'integer',
                Rule::exists('companies', 'id')->where('is_active', true),
            ],
        ], [
            'origin_company_id.required' => 'Pilih perusahaan asal utama.',
            'origin_company_id.exists' => 'Perusahaan asal harus terdaftar dan berstatus aktif.',
        ]);

        DB::transaction(function () use ($data, $auditTrail): void {
            $settings = TransportCompanySetting::query()
                ->lockForUpdate()
                ->firstOrFail();
            $before = $settings->origin_company_id;
            $settings->update($data);

            $auditTrail->record('transport_company_settings.updated', $settings, [
                'before' => ['origin_company_id' => $before],
                'after' => ['origin_company_id' => $settings->origin_company_id],
            ]);
        });

        return redirect()
            ->route('admin.transport-company-settings.edit')
            ->with('status', 'Pengaturan perusahaan asal utama berhasil diperbarui.');
    }
}
