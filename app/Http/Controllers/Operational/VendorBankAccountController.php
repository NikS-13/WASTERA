<?php

namespace App\Http\Controllers\Operational;

use App\Http\Controllers\Controller;
use App\Models\TransportTransaction;
use App\Models\VendorBankAccount;
use App\Services\AuditTrail;
use App\Services\XenditPayoutGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class VendorBankAccountController extends Controller
{
    public function store(
        Request $request,
        TransportTransaction $transaction,
        AuditTrail $auditTrail,
        XenditPayoutGateway $payoutGateway,
    ): RedirectResponse {
        $accountNumber = preg_replace('/[\s-]+/', '', (string) $request->input('account_number'));
        $request->merge(['account_number' => $accountNumber === '' ? null : $accountNumber]);
        $validator = Validator::make($request->all(), [
            'account_holder_name' => ['required', 'string', 'max:255'],
            'account_number' => ['required', 'regex:/^[0-9]{1,34}$/'],
            'bank_code' => ['required', Rule::in(array_keys($payoutGateway->indonesiaBankOptions()))],
        ], [
            'bank_code.required' => 'Pilih bank tujuan.',
            'bank_code.in' => 'Bank tujuan belum tersedia untuk transfer.',
            'account_number.regex' => 'Nomor rekening hanya boleh berisi angka.',
        ]);

        if ($validator->fails()) {
            return back()
                ->withErrors($validator)
                ->withInput($request->except('account_number'));
        }

        $data = $validator->validated();
        $accountLengthError = $payoutGateway->validateIndonesianAccountNumber(
            $data['bank_code'],
            $data['account_number'],
        );

        if ($accountLengthError !== null) {
            return back()
                ->withErrors(['account_number' => $accountLengthError])
                ->withInput($request->except('account_number'));
        }

        $bankAccount = DB::transaction(function () use ($data, $transaction, $auditTrail, $payoutGateway, $request): VendorBankAccount {
            $bankAccount = $transaction->vendor->bankAccounts()->create([
                'account_holder_name' => $data['account_holder_name'],
                'account_number' => $data['account_number'],
                'bank_code' => $data['bank_code'],
                'is_active' => true,
            ]);

            $auditTrail->record('vendor_bank_account.created', $bankAccount, [
                'vendor_id' => $transaction->vendor_id,
                'bank' => $payoutGateway->indonesiaBankOptions()[$data['bank_code']],
                'account_number_last_four' => substr($data['account_number'], -4),
            ], null, $request->user());

            return $bankAccount;
        });

        return redirect()->route('transactions.show', $transaction)
            ->with('status', 'Rekening '.$payoutGateway->indonesiaBankOptions()[$bankAccount->bank_code].' berhasil ditambahkan.');
    }

    public function update(
        Request $request,
        TransportTransaction $transaction,
        VendorBankAccount $bankAccount,
        AuditTrail $auditTrail,
        XenditPayoutGateway $payoutGateway,
    ): RedirectResponse {
        abort_unless($bankAccount->vendor_id === $transaction->vendor_id, 404);

        $accountNumber = preg_replace('/[\s-]+/', '', (string) $request->input('account_number'));
        $request->merge(['account_number' => $accountNumber === '' ? null : $accountNumber]);
        $validator = Validator::make($request->all(), [
            'account_holder_name' => ['required', 'string', 'max:255'],
            'account_number' => ['nullable', 'regex:/^[0-9]{1,34}$/'],
            'bank_code' => ['required', Rule::in(array_keys($payoutGateway->indonesiaBankOptions()))],
        ], [
            'bank_code.required' => 'Pilih bank tujuan.',
            'bank_code.in' => 'Bank tujuan belum tersedia untuk transfer.',
            'account_number.regex' => 'Nomor rekening hanya boleh berisi angka.',
        ]);

        if ($validator->fails()) {
            return back()
                ->withErrors($validator)
                ->withInput($request->except('account_number'));
        }

        $data = $validator->validated();

        if (blank($data['account_number'] ?? null)) {
            unset($data['account_number']);
        } else {
            $accountLengthError = $payoutGateway->validateIndonesianAccountNumber(
                $data['bank_code'],
                $data['account_number'],
            );

            if ($accountLengthError !== null) {
                return back()
                    ->withErrors(['account_number' => $accountLengthError])
                    ->withInput($request->except('account_number'));
            }
        }

        DB::transaction(function () use ($data, $request, $bankAccount, $auditTrail, $payoutGateway): void {
            $lockedAccount = VendorBankAccount::query()
                ->whereKey($bankAccount->id)
                ->lockForUpdate()
                ->firstOrFail();
            $beforeAccountNumber = $lockedAccount->account_number;
            $before = [
                'account_holder_name' => $lockedAccount->account_holder_name,
                'bank' => $payoutGateway->indonesiaBankOptions()[$lockedAccount->bank_code] ?? 'Bank belum tersedia',
                'account_number_last_four' => filled($beforeAccountNumber) ? substr($beforeAccountNumber, -4) : null,
            ];
            $lockedAccount->update($data);
            $afterAccountNumber = $lockedAccount->account_number;

            $auditTrail->record('vendor_bank_account.updated', $lockedAccount, [
                'before' => $before,
                'after' => [
                    'account_holder_name' => $lockedAccount->account_holder_name,
                    'bank' => $payoutGateway->indonesiaBankOptions()[$lockedAccount->bank_code],
                    'account_number_last_four' => filled($afterAccountNumber) ? substr($afterAccountNumber, -4) : null,
                ],
            ], null, $request->user());
        });

        return redirect()->route('transactions.show', $transaction)
            ->with('status', 'Rekening vendor berhasil diperbarui.');
    }

    public function toggleStatus(
        Request $request,
        TransportTransaction $transaction,
        VendorBankAccount $bankAccount,
        AuditTrail $auditTrail,
    ): RedirectResponse {
        abort_unless($bankAccount->vendor_id === $transaction->vendor_id, 404);

        DB::transaction(function () use ($request, $bankAccount, $auditTrail): void {
            $lockedAccount = VendorBankAccount::query()
                ->whereKey($bankAccount->id)
                ->lockForUpdate()
                ->firstOrFail();
            $wasActive = $lockedAccount->is_active;
            $lockedAccount->update(['is_active' => ! $wasActive]);
            $auditTrail->record('vendor_bank_account.status_changed', $lockedAccount, [
                'before' => ['is_active' => $wasActive],
                'after' => ['is_active' => $lockedAccount->is_active],
            ], null, $request->user());
        });

        return redirect()->route('transactions.show', $transaction)
            ->with('status', 'Status rekening berhasil diperbarui.');
    }
}
