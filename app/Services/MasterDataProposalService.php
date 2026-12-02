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
use Illuminate\Database\Eloquent\Model;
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
            'locations' => ['company_id', 'name', 'location_type'],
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
                    'capacity' => ['label' => 'Kapasitas', 'type' => 'number', 'rules' => ['nullable', 'numeric', 'min:0', 'max:999999999']],
                    'capacity_unit' => ['label' => 'Satuan kapasitas', 'type' => 'select', 'rules' => ['nullable', 'required_with:capacity', Rule::in(['ton', 'm3'])], 'options' => ['ton' => 'Ton (berat)', 'm3' => 'm³ (volume)']],
                    'vendor_id' => ['label' => 'Vendor pemilik/pengelola', 'type' => 'number', 'rules' => ['integer', Rule::exists('vendors', 'id')]],
                ],
            ],
            'locations' => [
                'label' => 'Lokasi',
                'resource' => 'locations',
                'model' => Location::class,
                'fields' => [
                    'company_id' => ['label' => 'Perusahaan', 'type' => 'select', 'rules' => ['integer', Rule::exists('companies', 'id')->where('is_active', true)]],
                    'name' => ['label' => 'Nama lokasi', 'type' => 'text', 'rules' => ['string', 'max:255']],
                    'location_type' => ['label' => 'Peran lokasi', 'type' => 'select', 'rules' => [Rule::in(['asal', 'tujuan', 'keduanya'])], 'options' => ['asal' => 'Asal', 'tujuan' => 'Tujuan', 'keduanya' => 'Asal dan tujuan']],
                    'address' => ['label' => 'Alamat', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:2000']],
                    'latitude' => ['label' => 'Latitude', 'type' => 'number', 'rules' => ['nullable', 'numeric', 'between:-90,90']],
                    'longitude' => ['label' => 'Longitude', 'type' => 'number', 'rules' => ['nullable', 'numeric', 'between:-180,180']],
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

            $before = null;
            if ($lockedProposal->type === 'add') {
                $record = new $model;
                $record->fill($lockedProposal->proposed_data + ['is_active' => true]);
                $record->save();
            } else {
                $record = $model::query()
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
}
