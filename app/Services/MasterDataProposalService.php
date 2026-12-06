<?php

namespace App\Services;

use App\Models\Location;
use App\Models\MasterDataProposal;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Models\VendorRate;
use App\Models\WasteType;
use App\Notifications\MasterDataProposalSubmitted;
use App\Support\VendorRatePeriodGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MasterDataProposalService
{
    /**
     * @return list<string>
     */
    public function requiredFields(string $category): array
    {
        return match ($category) {
            'vendors' => ['name'],
            'vehicles' => ['plate_number', 'vehicle_type', 'vendor_id'],
            'locations' => ['company_id', 'location_type', 'address'],
            'waste-types' => ['name', 'category'],
            'vendor-rates' => ['vendor_id', 'waste_type_id', 'rate', 'effective_from'],
            default => [],
        };
    }

    /**
     * @return array{
     *     label:string,
     *     resource:string,
     *     model:class-string<Model>,
     *     fields:array<string, array{label:string, type:string, rules:list<mixed>, options?:array<int|string, string>}>
     * }
     */
    public function definition(string $category): array
    {
        $definitions = [
            'vendors' => [
                'label' => 'Vendor',
                'resource' => 'vendors',
                'model' => Vendor::class,
                'fields' => [
                    'name' => ['label' => 'Nama vendor', 'type' => 'text', 'rules' => ['string', 'max:255']],
                    'contact_name' => ['label' => 'Nama kontak', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:255']],
                    'email' => ['label' => 'Email', 'type' => 'email', 'rules' => ['nullable', 'email', 'max:255']],
                    'phone' => ['label' => 'Nomor telepon', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:40']],
                    'address' => ['label' => 'Alamat', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:2000']],
                ],
            ],
            'vehicles' => [
                'label' => 'Kendaraan',
                'resource' => 'vehicles',
                'model' => Vehicle::class,
                'fields' => [
                    'plate_number' => ['label' => 'Nomor Polisi (NOPOL)', 'type' => 'text', 'rules' => ['string', 'max:32']],
                    'vehicle_type' => ['label' => 'Jenis kendaraan', 'type' => 'text', 'rules' => ['string', 'max:100']],
                    'vendor_id' => ['label' => 'Vendor pemilik/pengelola', 'type' => 'number', 'rules' => ['integer', Rule::exists('vendors', 'id')]],
                ],
            ],
            'locations' => [
                'label' => 'Lokasi',
                'resource' => 'locations',
                'model' => Location::class,
                'fields' => [
                    'company_id' => ['label' => 'Perusahaan', 'type' => 'select', 'rules' => ['integer', Rule::exists('companies', 'id')->where('is_active', true)]],
                    'location_type' => ['label' => 'Peran lokasi', 'type' => 'select', 'rules' => [Rule::in(['asal', 'tujuan', 'keduanya'])], 'options' => ['asal' => 'Asal', 'tujuan' => 'Tujuan', 'keduanya' => 'Asal dan tujuan']],
                    'address' => ['label' => 'Alamat lengkap', 'type' => 'textarea', 'rules' => ['string', 'max:2000']],
                ],
            ],
            'waste-types' => [
                'label' => 'Barang/Material',
                'resource' => 'waste-types',
                'model' => WasteType::class,
                'fields' => [
                    'name' => ['label' => 'Nama Barang/Material', 'type' => 'text', 'rules' => ['string', 'max:255']],
                    'code' => ['label' => 'Kode', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:255']],
                    'category' => ['label' => 'Kategori', 'type' => 'select', 'rules' => [Rule::in(['B3', 'Non-B3'])], 'options' => ['B3' => 'B3', 'Non-B3' => 'Non-B3']],
                    'description' => ['label' => 'Keterangan', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:2000']],
                ],
            ],
            'vendor-rates' => [
                'label' => 'Tarif vendor',
                'resource' => 'vendor-rates',
                'model' => VendorRate::class,
                'fields' => [
                    'vendor_id' => ['label' => 'Vendor', 'type' => 'number', 'rules' => ['integer', Rule::exists('vendors', 'id')]],
                    'waste_type_id' => ['label' => 'Nama Barang/Material', 'type' => 'number', 'rules' => ['integer', Rule::exists('waste_types', 'id')]],
                    'rate' => ['label' => 'Tarif jasa pengangkutan per ton (Rp)', 'type' => 'number', 'rules' => ['numeric', 'min:0', 'max:9999999999999.99']],
                    'effective_from' => ['label' => 'Berlaku sejak', 'type' => 'date', 'rules' => ['date']],
                    'effective_to' => ['label' => 'Berlaku sampai', 'type' => 'date', 'rules' => ['nullable', 'date', 'after_or_equal:effective_from']],
                ],
            ],
        ];

        abort_unless(isset($definitions[$category]), 404);

        return $definitions[$category];
    }

    /**
     * @param  array<string, mixed>  $proposedData
     */
    public function submit(
        User $submitter,
        string $category,
        string $type,
        ?int $targetId,
        array $proposedData,
        string $reason,
        AuditTrail $auditTrail,
    ): MasterDataProposal {
        return DB::transaction(function () use ($submitter, $category, $type, $targetId, $proposedData, $reason, $auditTrail): MasterDataProposal {
            $proposal = MasterDataProposal::create([
                'submitted_by' => $submitter->getKey(),
                'category' => $category,
                'type' => $type,
                'target_id' => $targetId,
                'proposed_data' => $proposedData,
                'reason' => $reason,
                'submitted_at' => now(),
                'status' => 'pending',
            ]);

            $auditTrail->record('master_data_proposal.submitted', $proposal, [
                'category' => $category,
                'type' => $type,
            ], $reason, $submitter);

            $administrators = User::query()
                ->where('role', 'admin')
                ->where('is_active', true)
                ->get()
                ->filter(fn (User $administrator): bool => $administrator->hasPermission('master-data.proposals.review'));

            if ($administrators->isEmpty()) {
                throw ValidationException::withMessages([
                    'category' => 'Saat ini belum ada Administrator aktif yang dapat menerima pengajuan.',
                ]);
            }

            Notification::send($administrators, new MasterDataProposalSubmitted($proposal));

            return $proposal;
        });
    }

    public function process(MasterDataProposal $proposal, User $administrator, AuditTrail $auditTrail): MasterDataProposal
    {
        return DB::transaction(function () use ($proposal, $administrator, $auditTrail): MasterDataProposal {
            $lockedProposal = MasterDataProposal::query()
                ->whereKey($proposal->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedProposal->status !== 'approved' || $lockedProposal->processed_at !== null) {
                throw ValidationException::withMessages([
                    'proposal' => 'Hanya pengajuan yang disetujui dan belum diproses yang dapat diterapkan.',
                ]);
            }

            $definition = $this->definition($lockedProposal->category);
            $model = $definition['model'];
            $rules = $this->validationRules(
                $lockedProposal->category,
                $lockedProposal->type,
                $lockedProposal->target_id,
                $lockedProposal->proposed_data,
            );
            validator($lockedProposal->proposed_data, $rules)->validate();

            $vendorRateRecord = null;
            if ($lockedProposal->category === 'vendor-rates') {
                $this->validateVendorRateProposal(
                    $lockedProposal->type,
                    $lockedProposal->target_id,
                    $lockedProposal->proposed_data,
                );
                $vendorRateRecord = $this->lockVendorRateProposal(
                    $lockedProposal->type,
                    $lockedProposal->target_id,
                    $lockedProposal->proposed_data,
                );
            }

            $before = null;
            if ($lockedProposal->type === 'add') {
                $record = new $model;
                $record->fill($lockedProposal->proposed_data
                    + ($lockedProposal->category === 'locations' ? ['name' => ''] : [])
                    + ['is_active' => true]);
                $record->save();
            } else {
                $record = $vendorRateRecord
                    ?? $model::query()
                        ->whereKey($lockedProposal->target_id)
                        ->lockForUpdate()
                        ->firstOrFail();
                $before = $record->only(array_keys($lockedProposal->proposed_data));
                $record->fill($lockedProposal->proposed_data)->save();
            }

            $lockedProposal->forceFill([
                'processed_at' => now(),
                'processed_resource' => $definition['resource'],
                'processed_record_id' => $record->getKey(),
            ])->save();

            $auditTrail->record('master_data_proposal.processed', $lockedProposal, [
                'resource' => $definition['resource'],
                'record_id' => $record->getKey(),
                'type' => $lockedProposal->type,
                'before' => $lockedProposal->type === 'update' ? $before : null,
                'after' => $lockedProposal->proposed_data,
            ], null, $administrator);

            return $lockedProposal;
        });
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function validationRules(string $category, string $type, ?int $targetId = null, array $proposedData = []): array
    {
        $definition = $this->definition($category);
        $requiredFields = $type === 'add' ? $this->requiredFields($category) : [];
        $rules = [];

        foreach ($definition['fields'] as $field => $metadata) {
            $required = in_array($field, $requiredFields, true)
                && ! ($category === 'locations' && $field === 'company_id');
            $rules[$field] = [
                $required ? 'required' : 'sometimes',
                ...$metadata['rules'],
            ];
        }

        if ($category === 'vendor-rates') {
            $existingWasteTypeId = $type === 'update' && $targetId !== null
                ? (int) VendorRate::query()->whereKey($targetId)->value('waste_type_id')
                : null;
            $rules['waste_type_id'] = [
                $type === 'add' ? 'required' : 'sometimes',
                'integer',
                Rule::exists('waste_types', 'id')->where(static function (QueryBuilder $query) use ($existingWasteTypeId): void {
                    $query->where('is_active', true);

                    if ($existingWasteTypeId !== null) {
                        $query->orWhere('id', $existingWasteTypeId);
                    }
                }),
            ];
        }

        $uniqueFields = match ($category) {
            'vehicles' => ['plate_number'],
            'waste-types' => ['name', 'code'],
            default => [],
        };

        foreach ($uniqueFields as $field) {
            $unique = Rule::unique((new $definition['model'])->getTable(), $field);

            if ($category === 'waste-types' && $field === 'name') {
                $materialCategory = $proposedData['category'] ?? (
                    $type === 'update' && $targetId !== null
                        ? WasteType::query()->whereKey($targetId)->value('category')
                        : null
                );
                $unique->where('category', $materialCategory);
            }

            if ($type === 'update' && $targetId !== null) {
                $unique->ignore($targetId);
            }

            $rules[$field][] = $unique;
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $proposedData
     */
    public function validateVendorRateProposal(string $type, ?int $targetId, array $proposedData): void
    {
        $existing = $type === 'update' && $targetId !== null
            ? VendorRate::query()->findOrFail($targetId)
            : null;
        $candidate = $this->vendorRateCandidate($existing, $proposedData);
        $wasteTypeQuery = WasteType::query()->whereKey($candidate['waste_type_id']);

        if ($existing === null || (int) $candidate['waste_type_id'] !== (int) $existing->waste_type_id) {
            $wasteTypeQuery->where('is_active', true);
        }

        if (! $wasteTypeQuery->exists()) {
            throw ValidationException::withMessages([
                'proposed_data.waste_type_id' => 'Pilih material yang masih aktif untuk tarif baru.',
            ]);
        }

        if (
            ($existing === null || $existing->is_active)
            && VendorRatePeriodGuard::hasOverlap(
                (int) $candidate['vendor_id'],
                (int) $candidate['waste_type_id'],
                (string) $candidate['effective_from'],
                filled($candidate['effective_to']) ? (string) $candidate['effective_to'] : null,
                $existing === null ? null : (int) $existing->getKey(),
            )
        ) {
            throw ValidationException::withMessages([
                'proposed_data.effective_from' => VendorRatePeriodGuard::OVERLAP_MESSAGE,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $proposedData
     */
    private function lockVendorRateProposal(string $type, ?int $targetId, array $proposedData): ?VendorRate
    {
        $existing = $type === 'update' && $targetId !== null
            ? VendorRate::query()->findOrFail($targetId)
            : null;
        $candidate = $this->vendorRateCandidate($existing, $proposedData);
        $vendorIds = [(int) $candidate['vendor_id']];

        if ($existing !== null) {
            $vendorIds[] = (int) $existing->vendor_id;
        }

        VendorRatePeriodGuard::lockVendors($vendorIds);
        VendorRatePeriodGuard::lockWasteType(
            (int) $candidate['waste_type_id'],
            $existing === null ? null : (int) $existing->waste_type_id,
        );

        if ($existing === null) {
            VendorRatePeriodGuard::assertNoOverlap(
                (int) $candidate['vendor_id'],
                (int) $candidate['waste_type_id'],
                (string) $candidate['effective_from'],
                filled($candidate['effective_to']) ? (string) $candidate['effective_to'] : null,
            );

            return null;
        }

        $locked = VendorRate::query()
            ->whereKey($existing->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        if (
            (int) $locked->vendor_id !== (int) $existing->vendor_id
            || (int) $locked->waste_type_id !== (int) $existing->waste_type_id
            || (string) $locked->getRawOriginal('effective_from') !== (string) $existing->getRawOriginal('effective_from')
            || (string) $locked->getRawOriginal('effective_to') !== (string) $existing->getRawOriginal('effective_to')
            || $locked->is_active !== $existing->is_active
        ) {
            throw ValidationException::withMessages([
                'target_id' => 'Tarif berubah saat pengajuan diproses. Muat ulang data sebelum mencoba kembali.',
            ]);
        }

        VendorRatePeriodGuard::assertNoOverlap(
            (int) $candidate['vendor_id'],
            (int) $candidate['waste_type_id'],
            (string) $candidate['effective_from'],
            filled($candidate['effective_to']) ? (string) $candidate['effective_to'] : null,
            (int) $locked->getKey(),
            $locked->is_active,
        );

        return $locked;
    }

    /**
     * @param  array<string, mixed>  $proposedData
     * @return array{vendor_id:mixed, waste_type_id:mixed, effective_from:mixed, effective_to:mixed}
     */
    private function vendorRateCandidate(?VendorRate $existing, array $proposedData): array
    {
        $attributes = $existing?->getAttributes() ?? [];

        return [
            'vendor_id' => array_key_exists('vendor_id', $proposedData) ? $proposedData['vendor_id'] : ($attributes['vendor_id'] ?? null),
            'waste_type_id' => array_key_exists('waste_type_id', $proposedData) ? $proposedData['waste_type_id'] : ($attributes['waste_type_id'] ?? null),
            'effective_from' => array_key_exists('effective_from', $proposedData) ? $proposedData['effective_from'] : ($attributes['effective_from'] ?? null),
            'effective_to' => array_key_exists('effective_to', $proposedData) ? $proposedData['effective_to'] : ($attributes['effective_to'] ?? null),
        ];
    }
}
