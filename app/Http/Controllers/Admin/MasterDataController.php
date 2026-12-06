<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Driver;
use App\Models\Location;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Models\VendorRate;
use App\Models\Warehouse;
use App\Models\WasteType;
use App\Services\AuditTrail;
use App\Support\AdminPermissionModules;
use App\Support\VendorRatePeriodGuard;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MasterDataController extends Controller
{
    public function index(Request $request, string $resource): View
    {
        $definition = $this->definition($resource);
        $this->authorizeAdministrator($resource);
        $model = $definition['model'];
        $query = $model::query();

        if ($definition['relations'] !== []) {
            $query->with($definition['relations']);
        }

        $query
            ->when($request->filled('q'), function ($query) use ($request, $definition): void {
                $term = '%'.trim($request->string('q')->toString()).'%';
                $query->where(function ($query) use ($term, $definition): void {
                    foreach ($definition['search'] as $index => $column) {
                        $method = $index === 0 ? 'where' : 'orWhere';
                        $query->{$method}($column, 'like', $term);
                    }
                });
            })
            ->when(in_array($request->query('status'), ['active', 'inactive'], true), function ($query) use ($request): void {
                $query->where('is_active', $request->query('status') === 'active');
            });

        return view('workspace.master-data.index', [
            'resource' => $resource,
            'definition' => $definition,
            'routePrefix' => $this->routePrefix(),
            'createRecord' => new $model,
            'records' => $query->orderBy($definition['sort'])->paginate(15)->withQueryString(),
        ]);
    }

    public function create(string $resource): View
    {
        $definition = $this->definition($resource, true);
        $this->authorizeAdministrator($resource);

        return view('workspace.master-data.form', [
            'resource' => $resource,
            'definition' => $definition,
            'routePrefix' => $this->routePrefix(),
            'record' => new $definition['model'],
        ]);
    }

    public function store(Request $request, string $resource, AuditTrail $auditTrail): RedirectResponse|JsonResponse
    {
        $definition = $this->definition($resource);
        $this->authorizeAdministrator($resource);
        $this->clearWarehouseForDestinationLocation($request, $resource);
        $this->normalizeVendorRateInput($request, $resource);
        $data = $this->validatedData(
            $request,
            $this->rules($definition, null, $resource),
            $resource === 'vendors',
            $this->validationMessages($resource),
        );
        if ($resource === 'locations') {
            $data['name'] = '';
        }

        $auditValues = $this->auditValues($resource, $data);
        $model = $definition['model'];
        try {
            DB::transaction(function () use ($model, $data, $resource, $auditTrail, $auditValues): void {
                if ($resource === 'vendor-rates') {
                    VendorRatePeriodGuard::lockVendors([(int) $data['vendor_id']]);
                    VendorRatePeriodGuard::lockWasteType((int) $data['waste_type_id']);
                    VendorRatePeriodGuard::assertNoOverlap(
                        (int) $data['vendor_id'],
                        (int) $data['waste_type_id'],
                        (string) $data['effective_from'],
                        filled($data['effective_to'] ?? null) ? (string) $data['effective_to'] : null,
                    );
                }

                $record = new $model;
                $record->fill($data + ['is_active' => true]);
                $record->save();
                $auditTrail->record('master_data.created', $record, [
                    'resource' => $resource,
                    'values' => $auditValues,
                ]);
            });
        } catch (QueryException $exception) {
            $this->rethrowUnlessWarehouseNameConflict($resource, $exception);
        }

        $message = $definition['label'].' berhasil ditambahkan.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 201);
        }

        return redirect()->route($this->routePrefix().'.index', $resource)->with('status', $message);
    }

    public function edit(string $resource, int $record): View
    {
        $definition = $this->definition($resource);
        $this->authorizeAdministrator($resource);
        $model = $definition['model'];
        $item = $model::findOrFail($record);
        $definition = $this->definition($resource, true, $item);

        return view('workspace.master-data.form', [
            'resource' => $resource,
            'definition' => $definition,
            'routePrefix' => $this->routePrefix(),
            'record' => $item,
        ]);
    }

    public function update(Request $request, string $resource, int $record, AuditTrail $auditTrail): RedirectResponse|JsonResponse
    {
        $definition = $this->definition($resource);
        $this->authorizeAdministrator($resource);
        $model = $definition['model'];
        $item = $model::findOrFail($record);
        $this->clearWarehouseForDestinationLocation($request, $resource);
        $this->normalizeVendorRateInput($request, $resource);
        $data = $this->validatedData(
            $request,
            $this->rules($definition, $item, $resource),
            $resource === 'vendors',
            $this->validationMessages($resource),
        );

        if ($resource === 'vendors' && blank($data['xendit_account_number'] ?? null)) {
            unset($data['xendit_account_number']);
        }

        $auditValues = $this->auditValues($resource, $data);
        $initialVendorId = $resource === 'vendor-rates' ? (int) $item->vendor_id : null;
        $initialWasteTypeId = $resource === 'vendor-rates' ? (int) $item->waste_type_id : null;
        $vendorIds = $resource === 'vendor-rates'
            ? [(int) $item->vendor_id, (int) $data['vendor_id']]
            : [];

        try {
            DB::transaction(function () use ($model, $record, $data, $resource, $auditTrail, $auditValues, $initialVendorId, $initialWasteTypeId, $vendorIds): void {
                if ($resource === 'vendor-rates') {
                    VendorRatePeriodGuard::lockVendors($vendorIds);
                    VendorRatePeriodGuard::lockWasteType((int) $data['waste_type_id'], $initialWasteTypeId);
                }

                $item = $model::whereKey($record)->lockForUpdate()->firstOrFail();

                if ($resource === 'vendor-rates') {
                    if (
                        (int) $item->vendor_id !== $initialVendorId
                        || (int) $item->waste_type_id !== $initialWasteTypeId
                    ) {
                        throw ValidationException::withMessages([
                            'vendor_id' => 'Tarif berubah saat formulir dibuka. Muat ulang sebelum menyimpan.',
                        ]);
                    }

                    VendorRatePeriodGuard::assertNoOverlap(
                        (int) $data['vendor_id'],
                        (int) $data['waste_type_id'],
                        (string) $data['effective_from'],
                        filled($data['effective_to'] ?? null) ? (string) $data['effective_to'] : null,
                        (int) $item->getKey(),
                        $item->is_active,
                    );
                }

                $before = Arr::except(Arr::only($item->getAttributes(), array_keys($data)), ['xendit_account_number']);

                if (
                    $resource === 'vendors'
                    && array_key_exists('xendit_account_number', $data)
                    && $item->xenditAccountNumberData()['status'] === 'unreadable'
                ) {
                    $attributes = $item->getAttributes();
                    unset($attributes['xendit_account_number']);
                    $item->setRawAttributes($attributes, true);
                }

                $item->update($data);
                $auditTrail->record('master_data.updated', $item, [
                    'resource' => $resource,
                    'before' => $before,
                    'after' => $auditValues,
                ]);
            });
        } catch (QueryException $exception) {
            $this->rethrowUnlessWarehouseNameConflict($resource, $exception);
        }

        $message = $definition['label'].' berhasil diperbarui.';

        if ($request->expectsJson()) {
            return response()->json(['message' => $message]);
        }

        return redirect()->route($this->routePrefix().'.index', $resource)->with('status', $message);
    }

    public function toggleStatus(string $resource, int $record, AuditTrail $auditTrail): RedirectResponse
    {
        $definition = $this->definition($resource);
        $this->authorizeAdministrator($resource);
        $model = $definition['model'];
        $initialVendorRate = $resource === 'vendor-rates' ? VendorRate::query()->findOrFail($record) : null;
        DB::transaction(function () use ($model, $record, $resource, $auditTrail, $initialVendorRate): void {
            if ($initialVendorRate instanceof VendorRate) {
                VendorRatePeriodGuard::lockVendors([(int) $initialVendorRate->vendor_id]);
                VendorRatePeriodGuard::lockWasteType(
                    (int) $initialVendorRate->waste_type_id,
                    $initialVendorRate->is_active ? (int) $initialVendorRate->waste_type_id : null,
                );
            }

            $item = $model::whereKey($record)->lockForUpdate()->firstOrFail();

            if ($initialVendorRate instanceof VendorRate) {
                if (
                    (int) $item->vendor_id !== (int) $initialVendorRate->vendor_id
                    || (int) $item->waste_type_id !== (int) $initialVendorRate->waste_type_id
                    || $item->is_active !== $initialVendorRate->is_active
                    || (string) $item->getRawOriginal('effective_from') !== (string) $initialVendorRate->getRawOriginal('effective_from')
                    || (string) $item->getRawOriginal('effective_to') !== (string) $initialVendorRate->getRawOriginal('effective_to')
                ) {
                    throw ValidationException::withMessages([
                        'vendor_id' => 'Tarif berubah saat tindakan diproses. Muat ulang sebelum mencoba kembali.',
                    ]);
                }

                if (! $item->is_active) {
                    VendorRatePeriodGuard::assertNoOverlap(
                        (int) $item->vendor_id,
                        (int) $item->waste_type_id,
                        $item->effective_from->toDateString(),
                        $item->effective_to?->toDateString(),
                        (int) $item->getKey(),
                    );
                }
            }

            $item->update(['is_active' => ! $item->is_active]);
            $auditTrail->record('master_data.status_changed', $item, [
                'resource' => $resource,
                'is_active' => $item->is_active,
            ]);
        });

        return back()->with('status', 'Status '.$definition['label'].' berhasil diperbarui.');
    }

    public function destroy(string $resource, int $record, AuditTrail $auditTrail): RedirectResponse
    {
        $definition = $this->definition($resource);
        $this->authorizeAdministrator($resource);
        $model = $definition['model'];

        $deleted = DB::transaction(function () use ($model, $record, $resource, $auditTrail): bool {
            $item = $model::query()->whereKey($record)->lockForUpdate()->firstOrFail();

            if ($this->hasOperationalReferences($resource, $record)) {
                return false;
            }

            $values = $item->getAttributes();

            if ($resource === 'vendors') {
                $values = Arr::except($values, ['xendit_account_number']);
            }

            $auditTrail->record('master_data.deleted', $item, [
                'resource' => $resource,
                'values' => $values,
            ]);
            $item->delete();

            return true;
        });

        if (! $deleted) {
            return back()->withErrors([
                'master_data' => 'Data ini sudah digunakan dalam proses operasional. Arsipkan data agar riwayat tetap utuh.',
            ]);
        }

        return redirect()->route($this->routePrefix().'.index', $resource)->with('status', $definition['label'].' berhasil dihapus.');
    }

    private function hasOperationalReferences(string $resource, int $record): bool
    {
        return match ($resource) {
            'vendors' => DB::table('vehicles')->where('vendor_id', $record)->exists()
                || DB::table('drivers')->where('vendor_id', $record)->exists()
                || DB::table('vendor_rates')->where('vendor_id', $record)->exists()
                || DB::table('transport_transactions')->where('vendor_id', $record)->exists(),
            'waste-types' => DB::table('vendor_rates')->where('waste_type_id', $record)->exists()
                || DB::table('transport_transactions')->where('waste_type_id', $record)->exists(),
            'vehicles' => DB::table('transport_transactions')->where('vehicle_id', $record)->exists(),
            'locations' => DB::table('transport_transactions')
                ->where(fn ($query) => $query
                    ->where('origin_location_id', $record)
                    ->orWhere('destination_location_id', $record))
                ->exists(),
            'companies' => DB::table('locations')->where('company_id', $record)->exists()
                || DB::table('warehouses')->where('company_id', $record)->exists(),
            'drivers' => DB::table('transport_transactions')->where('driver_id', $record)->exists(),
            'warehouses' => DB::table('transport_transactions')->where('warehouse_id', $record)->exists()
                || DB::table('locations')->where('warehouse_id', $record)->exists(),
            'vendor-rates' => false,
            default => true,
        };
    }

    /**
     * @return array{
     *     label:string,
     *     model:class-string<Model>,
     *     sort:string,
     *     columns:array<string, string>,
     *     search:list<string>,
     *     relations:list<string>,
     *     fields:array<string, array{label:string, type:string, rules:list<mixed>, options?:array<int|string, string>, option_company_ids?:array<int, int>, unique?:bool, unique_with?:list<string>, help?:string, required_with?:string}>
     * }
     */
    private function definition(string $resource, bool $includeFormOptions = false, ?Model $record = null): array
    {
        $definitions = [
            'vendors' => [
                'label' => 'Vendor',
                'model' => Vendor::class,
                'sort' => 'name',
                'columns' => ['name' => 'Nama vendor', 'contact_name' => 'Kontak', 'email' => 'Email'],
                'search' => ['name', 'contact_name', 'email'],
                'relations' => [],
                'fields' => [
                    'name' => ['label' => 'Nama vendor', 'type' => 'text', 'rules' => ['required', 'string', 'max:255']],
                    'contact_name' => ['label' => 'Nama kontak', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:255']],
                    'email' => ['label' => 'Email', 'type' => 'email', 'rules' => ['nullable', 'email', 'max:255']],
                    'phone' => ['label' => 'Nomor telepon', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:40']],
                    'address' => ['label' => 'Kota/kabupaten/desa penerima', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:255']],
                    'street_line_1' => [
                        'label' => 'Alamat jalan penerima (baris 1)',
                        'type' => 'text',
                        'rules' => ['nullable', 'string', 'max:255'],
                        'help' => 'Isi alamat jalan terverifikasi untuk pembayaran. Jangan ulangi kota/kabupaten di field ini.',
                    ],
                ],
            ],
            'companies' => [
                'label' => 'Perusahaan',
                'model' => Company::class,
                'sort' => 'name',
                'columns' => ['name' => 'Nama perusahaan/PT'],
                'search' => ['name'],
                'relations' => [],
                'fields' => [
                    'name' => ['label' => 'Nama perusahaan/PT', 'type' => 'text', 'rules' => ['required', 'string', 'max:255'], 'unique' => true],
                ],
            ],
            'waste-types' => [
                'label' => 'Barang/Material',
                'model' => WasteType::class,
                'sort' => 'name',
                'columns' => ['name' => 'Nama barang', 'category' => 'Kategori', 'code' => 'Kode'],
                'search' => ['name', 'category', 'code'],
                'relations' => [],
                'fields' => [
                    'name' => ['label' => 'Nama barang/material', 'type' => 'text', 'rules' => ['required', 'string', 'max:255'], 'unique' => true, 'unique_with' => ['category']],
                    'code' => ['label' => 'Kode (opsional)', 'type' => 'text', 'rules' => ['nullable', 'string', 'max:255'], 'unique' => true],
                    'category' => ['label' => 'Kategori', 'type' => 'select', 'rules' => ['required', Rule::in(['B3', 'Non-B3'])], 'options' => ['B3' => 'B3', 'Non-B3' => 'Non-B3']],
                    'description' => ['label' => 'Keterangan', 'type' => 'textarea', 'rules' => ['nullable', 'string', 'max:2000']],
                ],
            ],
            'vehicles' => [
                'label' => 'Kendaraan',
                'model' => Vehicle::class,
                'sort' => 'plate_number',
                'columns' => [
                    'vendor.name' => 'Vendor pemilik/pengelola',
                    'vehicle_type' => 'Jenis kendaraan',
                    'plate_number' => 'Nomor Polisi (NOPOL)',
                ],
                'search' => ['plate_number', 'vehicle_type'],
                'relations' => ['vendor'],
                'fields' => [
                    'vendor_id' => ['label' => 'Vendor pemilik/pengelola', 'type' => 'select', 'rules' => ['required', Rule::exists('vendors', 'id')]],
                    'vehicle_type' => ['label' => 'Jenis kendaraan', 'type' => 'text', 'rules' => ['required', 'string', 'max:100']],
                    'plate_number' => ['label' => 'Nomor Polisi (NOPOL)', 'type' => 'text', 'rules' => ['required', 'string', 'max:32'], 'unique' => true],
                ],
            ],
            'drivers' => [
                'label' => 'Sopir',
                'model' => Driver::class,
                'sort' => 'name',
                'columns' => ['name' => 'Nama sopir', 'phone' => 'Nomor HP', 'vendor.name' => 'Vendor'],
                'search' => ['name', 'phone'],
                'relations' => ['vendor'],
                'fields' => [
                    'vendor_id' => ['label' => 'Vendor pengangkut', 'type' => 'select', 'rules' => ['required', Rule::exists('vendors', 'id')]],
                    'name' => ['label' => 'Nama sopir', 'type' => 'text', 'rules' => ['required', 'string', 'max:255']],
                    'phone' => ['label' => 'Nomor HP', 'type' => 'text', 'rules' => ['required', 'string', 'max:40']],
                ],
            ],
            'locations' => [
                'label' => 'Lokasi',
                'model' => Location::class,
                'sort' => 'company_id',
                'columns' => ['company.name' => 'Perusahaan', 'location_type' => 'Peran lokasi', 'warehouse.name' => 'Gudang', 'address' => 'Alamat'],
                'search' => ['location_type', 'address'],
                'relations' => ['company', 'warehouse'],
                'fields' => [
                    'company_id' => [
                        'label' => 'Perusahaan/PT',
                        'type' => 'select',
                        'rules' => [
                            'required',
                            Rule::exists('companies', 'id')->where(static function (QueryBuilder $query): void {
                                $query->where('is_active', true);
                            }),
                        ],
                    ],
                    'location_type' => ['label' => 'Peran lokasi', 'type' => 'select', 'rules' => ['required', Rule::in(['asal', 'tujuan'])], 'options' => ['asal' => 'Asal', 'tujuan' => 'Tujuan']],
                    'address' => ['label' => 'Alamat lengkap', 'type' => 'textarea', 'rules' => ['required', 'string', 'max:2000']],
                    'warehouse_id' => [
                        'label' => 'Gudang (lokasi asal)',
                        'type' => 'select',
                        'rules' => [
                            'nullable',
                            'integer',
                            Rule::exists('warehouses', 'id')->where(static function (QueryBuilder $query): void {
                                $query->where('company_id', request()->input('company_id'))
                                    ->where(function (QueryBuilder $warehouseQuery): void {
                                        $warehouseQuery->where('is_active', true);

                                        if (request()->route('record') !== null) {
                                            $warehouseQuery->orWhere('id', Location::query()
                                                ->whereKey(request()->route('record'))
                                                ->value('warehouse_id'));
                                        }
                                    });
                            }),
                        ],
                        'help' => 'Opsional. Pilih gudang milik perusahaan yang sama; jika kosong, pengangkutan langsung dari lokasi.',
                    ],
                ],
            ],
            'warehouses' => [
                'label' => 'Gudang',
                'model' => Warehouse::class,
                'sort' => 'name',
                'columns' => ['company.name' => 'Perusahaan', 'name' => 'Nama gudang', 'address' => 'Alamat lengkap'],
                'search' => ['name', 'address'],
                'relations' => ['company'],
                'fields' => [
                    'company_id' => [
                        'label' => 'Perusahaan/PT',
                        'type' => 'select',
                        'rules' => [
                            'required',
                            Rule::exists('companies', 'id')->where(static function (QueryBuilder $query): void {
                                $query->where('is_active', true);
                            }),
                        ],
                    ],
                    'name' => ['label' => 'Nama gudang', 'type' => 'text', 'rules' => ['required', 'string', 'max:255'], 'unique' => true, 'unique_with' => ['company_id']],
                    'address' => ['label' => 'Alamat lengkap', 'type' => 'textarea', 'rules' => ['required', 'string', 'max:2000']],
                ],
            ],
            'vendor-rates' => [
                'label' => 'Tarif vendor',
                'model' => VendorRate::class,
                'sort' => 'effective_from',
                'columns' => [
                    'vendor.name' => 'Vendor',
                    'wasteType.name' => 'Nama Barang',
                    'wasteType.category' => 'Klasifikasi',
                    'rate' => 'Tarif jasa per ton (Rp)',
                    'effective_from' => 'Berlaku sejak',
                ],
                'search' => ['rate'],
                'relations' => ['vendor', 'wasteType'],
                'fields' => [
                    'vendor_id' => ['label' => 'Vendor', 'type' => 'select', 'rules' => ['required', Rule::exists('vendors', 'id')]],
                    'waste_type_id' => [
                        'label' => 'Nama Barang/Material',
                        'type' => 'select',
                        'rules' => ['required', Rule::exists('waste_types', 'id')],
                    ],
                    'rate' => [
                        'label' => 'Tarif jasa pengangkutan per ton (Rp)',
                        'type' => 'text',
                        'rules' => ['required', 'integer', 'min:0', 'max:9999999999999'],
                        'help' => 'Masukkan Rupiah bulat, misalnya 150000 atau 150.000. Biaya jasa vendor per ton Netto; bukan harga jual limbah.',
                    ],
                    'effective_from' => ['label' => 'Berlaku sejak', 'type' => 'date', 'rules' => ['required', 'date']],
                    'effective_to' => ['label' => 'Berlaku sampai (opsional)', 'type' => 'date', 'rules' => ['nullable', 'date', 'after_or_equal:effective_from']],
                ],
            ],
        ];

        abort_unless(isset($definitions[$resource]), 404);

        if ($includeFormOptions) {
            $options = match ($resource) {
                'vehicles', 'drivers', 'vendor-rates' => [
                    'vendor_id' => Vendor::query()->orderBy('name')->pluck('name', 'id')->all(),
                ],
                'locations' => [
                    'company_id' => Company::query()
                        ->where('is_active', true)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all(),
                    'warehouse_id' => Warehouse::query()
                        ->where('is_active', true)
                        ->with('company:id,name')
                        ->orderBy('name')
                        ->get()
                        ->mapWithKeys(static fn (Warehouse $warehouse): array => [
                            $warehouse->getKey() => $warehouse->name.' · '.$warehouse->company?->name,
                        ])
                        ->all(),
                    'warehouse_id_company_ids' => Warehouse::query()
                        ->where('is_active', true)
                        ->pluck('company_id', 'id')
                        ->map(static fn ($companyId): int => (int) $companyId)
                        ->all(),
                ],
                'warehouses' => [
                    'company_id' => Company::query()
                        ->where('is_active', true)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all(),
                ],
                default => [],
            };

            if ($resource === 'vendor-rates') {
                $options['waste_type_id'] = WasteType::query()
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'name', 'category'])
                    ->mapWithKeys(static fn (WasteType $wasteType): array => [
                        $wasteType->id => $wasteType->name.' · '.$wasteType->category,
                    ])
                    ->all();

                if ($record instanceof VendorRate && $record->wasteType !== null && ! $record->wasteType->is_active) {
                    $wasteType = $record->wasteType;
                    $options['waste_type_id'][$wasteType->getKey()] = $wasteType->name.' · '.$wasteType->category.' · Nonaktif';
                }
            }

            foreach ($options as $field => $fieldOptions) {
                if ($field === 'warehouse_id_company_ids') {
                    $definitions[$resource]['fields']['warehouse_id']['option_company_ids'] = $fieldOptions;
                } elseif (isset($definitions[$resource]['fields'][$field])) {
                    $definitions[$resource]['fields'][$field]['options'] = $fieldOptions;
                }
            }
        }

        return $definitions[$resource];
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, array<int, mixed>>
     */
    private function rules(array $definition, ?Model $record = null, ?string $resource = null): array
    {
        $rules = [];

        foreach ($definition['fields'] as $field => $metadata) {
            $rules[$field] = $metadata['rules'];

            if ($resource === 'locations' && $field === 'location_type' && $record instanceof Location) {
                $rules[$field] = [
                    'required',
                    Rule::in($record->location_type === 'keduanya'
                        ? ['asal', 'tujuan', 'keduanya']
                        : ['asal', 'tujuan']),
                ];
            }

            if ($resource === 'locations' && $field === 'warehouse_id' && $record instanceof Location) {
                $rules[$field][2] = Rule::exists('warehouses', 'id')->where(
                    static function (QueryBuilder $query) use ($record): void {
                        $query->where('company_id', request()->input('company_id'))
                            ->where(function (QueryBuilder $warehouseQuery) use ($record): void {
                                $warehouseQuery->where('is_active', true);

                                if ($record->warehouse_id !== null) {
                                    $warehouseQuery->orWhere('id', $record->warehouse_id);
                                }
                            });
                    },
                );
            }

            if ($metadata['unique'] ?? false) {
                $unique = Rule::unique($record?->getTable() ?? (new $definition['model'])->getTable(), $field);

                foreach ($metadata['unique_with'] ?? [] as $column) {
                    $unique->where($column, request()->input($column));
                }

                if ($record !== null) {
                    $unique->ignore($record->getKey());
                }

                $rules[$field][] = $unique;
            }
        }

        if ($resource === 'vendor-rates') {
            $rules['waste_type_id'] = [
                'required',
                Rule::exists('waste_types', 'id')->where(static function (QueryBuilder $query) use ($record): void {
                    $query->where('is_active', true);

                    if ($record instanceof VendorRate) {
                        $query->orWhere('id', $record->waste_type_id);
                    }
                }),
            ];

            if (! ($record instanceof VendorRate) || $record->is_active) {
                $rules['effective_from'][] = function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    $vendorId = filter_var(request()->input('vendor_id'), FILTER_VALIDATE_INT);
                    $wasteTypeId = filter_var(request()->input('waste_type_id'), FILTER_VALIDATE_INT);
                    $effectiveTo = request()->input('effective_to');

                    if (
                        $vendorId === false
                        || $wasteTypeId === false
                        || ! is_string($value)
                        || strtotime($value) === false
                        || (filled($effectiveTo) && (! is_string($effectiveTo) || strtotime($effectiveTo) === false))
                    ) {
                        return;
                    }

                    if (VendorRatePeriodGuard::hasOverlap(
                        (int) $vendorId,
                        (int) $wasteTypeId,
                        date('Y-m-d', strtotime($value)),
                        filled($effectiveTo) ? date('Y-m-d', strtotime((string) $effectiveTo)) : null,
                        $record instanceof VendorRate ? (int) $record->getKey() : null,
                    )) {
                        $fail(VendorRatePeriodGuard::OVERLAP_MESSAGE);
                    }
                };
            }
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function auditValues(string $resource, array $data): array
    {
        if ($resource === 'vendors' && array_key_exists('xendit_account_number', $data)) {
            $accountNumberUpdated = filled($data['xendit_account_number']);
            unset($data['xendit_account_number']);

            if ($accountNumberUpdated) {
                $data['xendit_account_number_updated'] = true;
            }
        }

        return $data;
    }

    /**
     * @return array<string, string>
     */
    private function validationMessages(string $resource): array
    {
        if ($resource === 'locations') {
            return [
                'address.required' => 'Alamat lengkap lokasi wajib diisi.',
            ];
        }

        return $resource === 'warehouses'
            ? [
                'company_id.exists' => 'Pilih perusahaan aktif yang memiliki gudang.',
                'name.unique' => 'Nama gudang sudah terdaftar pada perusahaan ini.',
                'address.required' => 'Alamat lengkap gudang wajib diisi.',
            ]
            : [];
    }

    private function rethrowUnlessWarehouseNameConflict(string $resource, QueryException $exception): never
    {
        $message = mb_strtolower($exception->getMessage());
        $isWarehouseNameConflict = str_contains($message, 'warehouses_company_id_name_unique')
            || str_contains($message, 'unique constraint failed: warehouses.company_id, warehouses.name');

        if ($resource !== 'warehouses' || ! $isWarehouseNameConflict) {
            throw $exception;
        }

        throw ValidationException::withMessages([
            'name' => 'Nama gudang sudah terdaftar pada perusahaan ini.',
        ]);
    }

    private function clearWarehouseForDestinationLocation(Request $request, string $resource): void
    {
        if ($resource === 'locations' && $request->input('location_type') === 'tujuan') {
            $request->merge(['warehouse_id' => null]);
        }
    }

    private function normalizeVendorRateInput(Request $request, string $resource): void
    {
        if ($resource !== 'vendor-rates') {
            return;
        }

        $rate = $request->input('rate');

        if (! is_string($rate) && ! is_int($rate)) {
            return;
        }

        $rate = trim((string) $rate);

        if (preg_match('/^\d{1,3}(?:\.\d{3})+$/', $rate) === 1) {
            $request->merge(['rate' => str_replace('.', '', $rate)]);
        }
    }

    /**
     * @param  array<string, mixed>  $rules
     * @param  array<string, string>  $messages
     * @return array<string, mixed>
     */
    private function validatedData(Request $request, array $rules, bool $protectLegacyAccount, array $messages = []): array
    {
        if (! $protectLegacyAccount) {
            return $request->validate($rules, $messages);
        }

        $validator = Validator::make($request->all(), $rules, $messages);

        if ($validator->fails()) {
            $request->replace($request->except('xendit_account_number'));

            throw new ValidationException($validator);
        }

        return $validator->validated();
    }

    private function routePrefix(): string
    {
        return request()->routeIs('operasional.*')
            ? 'operasional.master-data'
            : 'admin.master-data';
    }

    private function authorizeAdministrator(string $resource): void
    {
        $user = request()->user();
        $permission = AdminPermissionModules::permissionForMasterDataResource($resource);

        abort_unless(
            $user !== null
            && $user->role === Role::Admin
            && $permission !== null
            && $user->hasPermission($permission),
            403,
        );
    }
}
