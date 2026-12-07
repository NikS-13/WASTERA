<?php

namespace App\Services;

use App\Models\VendorBankAccount;
use App\Models\VendorInvoice;
use App\Models\VendorInvoicePayment;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class XenditPayoutGateway
{
    /**
     * @return array<string, string>
     */
    public function indonesiaBankOptions(): array
    {
        return [
            'CENAIDJA' => 'Bank Central Asia (BCA)',
            'BRINIDJA' => 'Bank Rakyat Indonesia (BRI)',
            'BNINIDJA' => 'Bank Negara Indonesia (BNI)',
            'BMRIIDJA' => 'Bank Mandiri',
            'BBBAIDJA' => 'Bank Permata',
            'BNIAIDJA' => 'CIMB Niaga',
            'IBBKIDJA' => 'Maybank Indonesia',
        ];
    }

    public function supportsIndonesianBank(?string $routingType, ?string $routingValue): bool
    {
        return $routingType === 'SWIFT'
            && $routingValue !== null
            && array_key_exists($routingValue, $this->indonesiaBankOptions());
    }

    public function validateIndonesianAccountNumber(string $routingValue, string $accountNumber): ?string
    {
        $length = strlen($accountNumber);

        $expectedRanges = [
            'CENAIDJA' => [10, 10],
            'BRINIDJA' => [13, 17],
            'BNINIDJA' => [7, 11],
            'BMRIIDJA' => [12, 17],
            'BBBAIDJA' => [7, 16],
        ];

        if (! array_key_exists($routingValue, $expectedRanges)) {
            return null;
        }

        [$minimum, $maximum] = $expectedRanges[$routingValue];

        if ($length < $minimum || $length > $maximum) {
            $lengthText = $minimum === $maximum
                ? $minimum.' digit'
                : $minimum.' sampai '.$maximum.' digit';

            return 'Nomor rekening '.$this->indonesiaBankOptions()[$routingValue]
                .' harus berisi '.$lengthText.'.';
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    public function sourceOfFundOptions(): array
    {
        return [
            'INVESTMENT' => 'INVESTMENT',
            'PERSONAL_SAVINGS' => 'PERSONAL_SAVINGS',
            'BUSINESS_REVENUE' => 'BUSINESS_REVENUE',
            'LEGACY' => 'LEGACY',
            'BUSINESS_ARRANGEMENT' => 'BUSINESS_ARRANGEMENT',
            'LOAN' => 'LOAN',
            'SALARY' => 'SALARY',
            'OTHER' => 'OTHER',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function purposeCodeOptions(): array
    {
        return [
            'SELF' => 'SELF',
            'FAMILY' => 'FAMILY',
            'EDUCATION' => 'EDUCATION',
            'MEDICAL' => 'MEDICAL',
            'HOTEL' => 'HOTEL',
            'TRAVEL' => 'TRAVEL',
            'UTILITIES' => 'UTILITIES',
            'LOAN_REPAYMENT' => 'LOAN_REPAYMENT',
            'TAX_PAYMENT' => 'TAX_PAYMENT',
            'RESIDENCE_PURCHASE' => 'RESIDENCE_PURCHASE',
            'RESIDENCE_RENT' => 'RESIDENCE_RENT',
            'INSURANCE' => 'INSURANCE',
            'MUTUAL_FUND' => 'MUTUAL_FUND',
            'SHARES_INVESTMENT' => 'SHARES_INVESTMENT',
            'DONATION' => 'DONATION',
            'ADVERTISING' => 'ADVERTISING',
            'ROYALTY_FEES' => 'ROYALTY_FEES',
            'BROKER_FEES' => 'BROKER_FEES',
            'ADVISORS' => 'ADVISORS',
            'OFFICE' => 'OFFICE',
            'CONSTRUCTION' => 'CONSTRUCTION',
            'SHIPMENT' => 'SHIPMENT',
            'EXPORT' => 'EXPORT',
            'DELIVERY' => 'DELIVERY',
            'TRADES' => 'TRADES',
            'SALARY' => 'SALARY',
            'REFUND' => 'REFUND',
            'OTHER' => 'OTHER',
        ];
    }

    /**
     * @return array{source_of_fund: string, purpose_code: string}|null
     */
    public function payoutDefaults(): ?array
    {
        $sourceOfFund = config('services.xendit.payout_defaults.source_of_fund');
        $purposeCode = config('services.xendit.payout_defaults.purpose_code');

        // Sandbox defaults keep testing usable; production still requires finance-approved values.
        if (! $this->isProduction()) {
            $sourceOfFund = filled($sourceOfFund) ? $sourceOfFund : 'BUSINESS_REVENUE';
            $purposeCode = filled($purposeCode) ? $purposeCode : 'SHIPMENT';
        }

        if (
            ! is_string($sourceOfFund)
            || ! array_key_exists($sourceOfFund, $this->sourceOfFundOptions())
            || ! is_string($purposeCode)
            || ! array_key_exists($purposeCode, $this->purposeCodeOptions())
        ) {
            return null;
        }

        return [
            'source_of_fund' => $sourceOfFund,
            'purpose_code' => $purposeCode,
        ];
    }

    public function isProduction(): bool
    {
        return filter_var(config('services.xendit.is_production'), FILTER_VALIDATE_BOOL);
    }

    public function isReady(): bool
    {
        return $this->configurationIssues() === [];
    }

    /**
     * @return list<string>
     */
    public function configurationIssues(): array
    {
        $secretKey = config('services.xendit.secret_key');
        $expectedPrefix = $this->isProduction() ? 'xnd_production_' : 'xnd_development_';
        $issues = [];

        if (! is_string($secretKey) || $secretKey === '') {
            $issues[] = 'XENDIT_SECRET_KEY belum dikonfigurasi.';
        } elseif (str_starts_with($secretKey, 'xnd_public_')) {
            $issues[] = 'XENDIT_SECRET_KEY berisi public key. Gunakan private secret key Xendit untuk payout server.';
        } elseif (! str_starts_with($secretKey, $expectedPrefix)) {
            $mode = $this->isProduction() ? 'produksi' : 'uji coba';
            $issues[] = 'XENDIT_SECRET_KEY tidak sesuai mode '.$mode.' yang dipilih.';
        }

        if (! filled(config('services.xendit.webhook_token'))) {
            $issues[] = 'XENDIT_WEBHOOK_TOKEN belum dikonfigurasi.';
        }

        return $issues;
    }

    public function createPayout(
        VendorInvoicePayment $payment,
        VendorInvoice $invoice,
        VendorBankAccount $bankAccount,
        string $sourceOfFund,
        string $purposeCode,
    ): Response {
        $vendor = $invoice->vendor;
        $accountNumberData = $bankAccount->accountNumberData();

        if ($accountNumberData['status'] === 'unreadable') {
            throw ValidationException::withMessages([
                'bank_account_id' => 'Nomor rekening vendor tidak dapat dibaca. Administrator harus memperbarui rekening sebelum transfer.',
            ]);
        }

        if ($accountNumberData['status'] !== 'readable' || ! is_string($accountNumberData['value'])) {
            throw ValidationException::withMessages([
                'bank_account_id' => 'Nomor rekening vendor belum tersedia untuk transfer.',
            ]);
        }

        $accountDetails = [
            'currency' => 'IDR',
            'account_country' => 'ID',
            'account_holder_name' => $bankAccount->account_holder_name,
            'account_number' => $accountNumberData['value'],
            'routing_type_1' => 'SWIFT',
            'routing_value_1' => $bankAccount->bank_code,
        ];
        $recipientAddress = ['country' => 'ID'];

        if (filled($vendor->address)) {
            $recipientAddress['city'] = Str::limit($vendor->address, 255, '');
        }

        if (filled($vendor->street_line_1)) {
            $recipientAddress['street_line_1'] = Str::limit($vendor->street_line_1, 255, '');
        }

        $payload = [
            'reference_id' => $payment->payment_reference,
            'recipient' => [
                'type' => 'BUSINESS',
                'business_name' => $vendor->name,
                'relationship' => 'SUPPLIER',
                'account_details' => $accountDetails,
                'address' => $recipientAddress,
            ],
            'payout_details' => [
                'source_currency' => 'IDR',
                'destination_currency' => 'IDR',
                'destination_amount' => (int) $payment->amount,
            ],
            'source_of_fund' => $sourceOfFund,
            'purpose_code' => $purposeCode,
            'description' => Str::limit('Invoice vendor '.$invoice->invoice_number, 100, ''),
            'metadata' => [
                'vendor_invoice_id' => (string) $invoice->id,
                'vendor_invoice_payment_id' => (string) $payment->id,
            ],
        ];

        return Http::acceptJson()
            ->withBasicAuth((string) config('services.xendit.secret_key'), '')
            ->withHeaders([
                'Api-version' => '2025-09-01',
                'Idempotency-key' => $payment->provider_idempotency_key,
            ])
            ->timeout(20)
            ->post('https://api.xendit.co/v3/payouts', $payload);
    }

    public function retrievePayout(string $payoutId): Response
    {
        return Http::acceptJson()
            ->withBasicAuth((string) config('services.xendit.secret_key'), '')
            ->withHeaders(['Api-version' => '2025-09-01'])
            ->timeout(20)
            ->get('https://api.xendit.co/v3/payouts/'.rawurlencode($payoutId));
    }

    /**
     * @return list<string>
     */
    public function validationFieldPaths(mixed $errors): array
    {
        if (! is_array($errors)) {
            return [];
        }

        $fields = [];
        $pending = [$errors];
        $visited = 0;

        while ($pending !== [] && $visited < 100 && count($fields) < 5) {
            $node = array_pop($pending);
            $visited++;

            if (is_string($node)) {
                preg_match_all(
                    '/(?<![A-Za-z0-9_-])(recipient|payout_details|source_of_fund|purpose_code|reference_id|description|metadata)(?:\.[A-Za-z][A-Za-z0-9_-]*|\[\d+\])*/',
                    $node,
                    $matches,
                );

                foreach ($matches[0] ?? [] as $field) {
                    $normalizedField = $this->normalizeValidationFieldPath($field);

                    if ($normalizedField !== null) {
                        $fields[] = $normalizedField;
                    }
                }

                $fields = array_values(array_unique($fields));

                continue;
            }

            if (! is_array($node)) {
                continue;
            }

            foreach (['field', 'path', 'property', 'loc'] as $key) {
                $field = $node[$key] ?? null;

                if (is_array($field)) {
                    $segments = array_values(array_filter(
                        $field,
                        fn (mixed $segment): bool => is_string($segment) || is_int($segment),
                    ));

                    if (in_array($segments[0] ?? null, ['body', 'query', 'path'], true)) {
                        array_shift($segments);
                    }

                    $field = implode('.', $segments);
                }

                if (is_string($field)) {
                    $field = $this->normalizeValidationFieldPath($field);

                    if ($field !== null) {
                        $fields[] = $field;
                    }
                }
            }

            $source = $node['source'] ?? null;

            if (is_array($source) && is_string($source['pointer'] ?? null)) {
                $field = $this->normalizeValidationFieldPath($source['pointer']);

                if ($field !== null) {
                    $fields[] = $field;
                }
            }

            foreach ($node as $key => $value) {
                if (is_string($key)) {
                    $field = $this->normalizeValidationFieldPath($key);

                    if ($field !== null && str_contains($field, '.')) {
                        $fields[] = $field;
                    }
                }

                if (is_array($value) || is_string($value)) {
                    $pending[] = $value;
                }
            }

            $fields = array_values(array_unique($fields));
        }

        return array_slice($fields, 0, 5);
    }

    /**
     * @param  array<string, mixed>  $responseData
     * @return array{response_keys: list<string>, errors: array<string, mixed>}
     */
    public function validationResponseShape(array $responseData): array
    {
        $knownResponseKeys = ['error_code', 'message', 'errors'];
        $responseKeys = array_values(array_intersect($knownResponseKeys, array_keys($responseData)));

        return [
            'response_keys' => $responseKeys,
            'errors' => $this->validationNodeShape($responseData['errors'] ?? null),
        ];
    }

    private function normalizeValidationFieldPath(string $field): ?string
    {
        if (str_starts_with($field, '/')) {
            $field = implode('.', array_map(
                fn (string $segment): string => str_replace(['~1', '~0'], ['/', '~'], $segment),
                array_slice(explode('/', $field), 1),
            ));
        }

        return preg_match('/^[A-Za-z][A-Za-z0-9_-]*(?:\.[A-Za-z][A-Za-z0-9_-]*|\[\d+\])*$/', $field) === 1
            ? $field
            : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function validationNodeShape(mixed $node, int $depth = 0): array
    {
        if (! is_array($node)) {
            return ['type' => get_debug_type($node)];
        }

        $shape = [
            'type' => array_is_list($node) ? 'list' : 'object',
            'count' => count($node),
        ];

        if ($depth >= 4) {
            return $shape;
        }

        $children = [];

        foreach (array_slice($node, 0, 12, true) as $key => $value) {
            $label = is_int($key) ? 'item_'.$key : $key;

            if (preg_match('/^[A-Za-z][A-Za-z0-9_.-]{0,64}$/', $label) !== 1) {
                continue;
            }

            $children[$label] = $this->validationNodeShape($value, $depth + 1);
        }

        if ($children !== []) {
            $shape['children'] = $children;
        }

        return $shape;
    }
}
