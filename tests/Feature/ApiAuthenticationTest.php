<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\TransactionStatus;
use App\Http\Middleware\EnsureApiAccountIsActive;
use App\Models\AccessPermission;
use App\Models\Company;
use App\Models\Driver;
use App\Models\Location;
use App\Models\TransportTransaction;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Models\Warehouse;
use App\Models\WasteType;
use App\Services\TransportWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApiAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_login_returns_a_twelve_hour_bearer_token_and_current_user_permissions(): void
    {
        $this->travelTo(now()->startOfSecond());

        $user = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
            'password' => 'Workspace-password-123',
        ]);

        $response = $this->postJson(route('api.v1.auth.login'), [
            'email' => strtoupper($user->email),
            'password' => 'Workspace-password-123',
            'area' => 'workspace',
            'device_name' => 'Android emulator',
        ])->assertOk()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.user.id', $user->id)
            ->assertJsonPath('data.user.role', Role::Operational->value);

        $accessToken = $response->json('data.access_token');
        $token = $user->tokens()->firstOrFail();

        $this->assertIsString($accessToken);
        $this->assertSame('Android: Android emulator', $token->name);
        $this->assertSame(['*'], $token->abilities);
        $this->assertEqualsWithDelta(43200, $token->created_at->diffInSeconds($token->expires_at), 2);
        $this->assertSame(
            hash('sha256', substr($accessToken, strpos($accessToken, '|') + 1)),
            $token->token,
        );
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'auth.api_login',
            'user_id' => $user->id,
        ]);

        $this->withToken($accessToken)
            ->getJson(route('api.v1.auth.me'))
            ->assertOk()
            ->assertJsonPath('data.role', Role::Operational->value);
    }

    public function test_admin_and_workspace_login_areas_are_separated_by_role(): void
    {
        $administrator = User::factory()->create([
            'role' => Role::Admin,
            'is_active' => true,
            'is_super_admin' => true,
            'password' => 'Admin-password-123',
        ]);
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
            'password' => 'Operator-password-123',
        ]);

        $this->postJson(route('api.v1.auth.login'), [
            'email' => $administrator->email,
            'password' => 'Admin-password-123',
            'area' => 'admin',
            'device_name' => 'Admin phone',
        ])->assertOk()
            ->assertJsonPath('data.user.role', Role::Admin->value);

        $this->postJson(route('api.v1.auth.login'), [
            'email' => $administrator->email,
            'password' => 'Admin-password-123',
            'area' => 'workspace',
            'device_name' => 'Admin phone',
        ])->assertForbidden();

        $this->postJson(route('api.v1.auth.login'), [
            'email' => $operator->email,
            'password' => 'Operator-password-123',
            'area' => 'admin',
            'device_name' => 'Operator phone',
        ])->assertForbidden();
    }

    public function test_invalid_credentials_and_inactive_accounts_receive_json_errors(): void
    {
        $inactiveUser = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => false,
            'password' => 'Inactive-password-123',
        ]);

        $this->postJson(route('api.v1.auth.login'), [
            'email' => $inactiveUser->email,
            'password' => 'Inactive-password-123',
            'area' => 'workspace',
            'device_name' => 'Android phone',
        ])->assertForbidden()
            ->assertJsonPath('message', 'Akun tidak aktif.');

        $this->postJson(route('api.v1.auth.login'), [
            'email' => $inactiveUser->email,
            'password' => 'Incorrect-password-123',
            'area' => 'workspace',
            'device_name' => 'Android phone',
        ])->assertUnauthorized()
            ->assertJsonPath('message', 'Email atau kata sandi tidak valid.');

        $this->postJson(route('api.v1.auth.login'), [
            'email' => 'missing@example.test',
            'password' => 'Incorrect-password-123',
            'area' => 'workspace',
            'device_name' => 'Android phone',
        ])->assertUnauthorized();

        $this->getJson(route('api.v1.auth.me'))->assertUnauthorized();
    }

    public function test_expired_and_revoked_tokens_are_rejected_and_logout_revokes_only_current_token(): void
    {
        $this->travelTo(now()->startOfSecond());

        $user = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $expiredToken = $user->createToken('expired device', ['*'], now()->subMinute());

        $this->withToken($expiredToken->plainTextToken)
            ->getJson(route('api.v1.auth.me'))
            ->assertUnauthorized();

        $loginResponse = $this->postJson(route('api.v1.auth.login'), [
            'email' => $user->email,
            'password' => 'password',
            'area' => 'workspace',
            'device_name' => 'Current phone',
        ])->assertOk();
        $accessToken = $loginResponse->json('data.access_token');
        $tokenId = $user->tokens()->where('name', 'Android: Current phone')->value('id');

        $this->withToken($accessToken)
            ->postJson(route('api.v1.auth.logout'))
            ->assertOk()
            ->assertJsonPath('message', 'Berhasil logout.');

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $tokenId]);
        Auth::forgetGuards();
        $this->withToken($accessToken)
            ->getJson(route('api.v1.auth.me'))
            ->assertUnauthorized();
    }

    public function test_me_and_permission_middleware_use_live_rbac_instead_of_token_abilities(): void
    {
        $user = User::factory()->create([
            'role' => Role::Weighing,
            'is_active' => true,
        ]);
        $loginResponse = $this->postJson(route('api.v1.auth.login'), [
            'email' => $user->email,
            'password' => 'password',
            'area' => 'workspace',
            'device_name' => 'Weighing phone',
        ])->assertOk();
        $accessToken = $loginResponse->json('data.access_token');
        $permission = AccessPermission::query()->where('key', 'reports.view')->firstOrFail();

        Route::get('/api/v1/__test/permission-probe', static function () {
            return response()->json(['data' => ['allowed' => true]]);
        })->middleware([
            'auth:sanctum',
            EnsureApiAccountIsActive::class,
            'permission:reports.view',
        ]);

        $this->withToken($accessToken)
            ->getJson('/api/v1/__test/permission-probe')
            ->assertForbidden();

        $user->permissionOverrides()->attach($permission->id, ['is_granted' => true]);
        $user->clearPermissionCache();

        $this->withToken($accessToken)
            ->getJson('/api/v1/__test/permission-probe')
            ->assertOk();

        $profile = $this->withToken($accessToken)
            ->getJson(route('api.v1.auth.me'))
            ->assertOk();

        $this->assertContains('reports.view', $profile->json('data.permissions'));
        $this->assertSame(['*'], $user->tokens()->whereKey(explode('|', $accessToken, 2)[0])->firstOrFail()->abilities);
    }

    public function test_dashboard_api_requires_dashboard_permission_and_scopes_tonnage_by_permission(): void
    {
        $user = User::factory()->create([
            'role' => Role::Weighing,
            'is_active' => true,
        ]);
        $token = $user->createToken('dashboard phone')->plainTextToken;

        $this->withToken($token)
            ->getJson(route('api.v1.dashboard'))
            ->assertOk()
            ->assertJsonPath('data.transactions', [])
            ->assertJsonMissingPath('data.tonnage_by_category');

        $reportsPermission = AccessPermission::query()->where('key', 'reports.view')->firstOrFail();
        $user->permissionOverrides()->attach($reportsPermission->id, ['is_granted' => true]);
        $user->clearPermissionCache();

        $this->withToken($token)
            ->getJson(route('api.v1.dashboard'))
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'metrics',
                    'transactions',
                    'tonnage_by_category' => ['B3', 'Non-B3'],
                ],
            ]);

        $dashboardPermission = AccessPermission::query()->where('key', 'dashboard.view')->firstOrFail();
        $user->permissionOverrides()->attach($dashboardPermission->id, ['is_granted' => false]);
        $user->clearPermissionCache();

        $this->withToken($token)
            ->getJson(route('api.v1.dashboard'))
            ->assertForbidden();
    }

    public function test_transaction_list_api_uses_effective_permission_and_paginated_data(): void
    {
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $operatorToken = $operator->createToken('operator phone')->plainTextToken;

        $this->withToken($operatorToken)
            ->getJson(route('api.v1.transactions.index', ['page' => 1]))
            ->assertOk()
            ->assertJsonPath('data.transactions', [])
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('meta.total', 0);

        $weigher = User::factory()->create([
            'role' => Role::Weighing,
            'is_active' => true,
        ]);
        $this->assertFalse($weigher->hasPermission('transactions.view'));
        $weigherToken = $weigher->createToken('weigher phone')->plainTextToken;
        Auth::forgetGuards();

        $this->withToken($weigherToken)
            ->getJson(route('api.v1.transactions.index'))
            ->assertForbidden();
    }

    public function test_mobile_transaction_api_supports_options_create_detail_update_and_workflow_actions(): void
    {
        Storage::fake('transport_documents');
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $token = $operator->createToken('operator mobile')->plainTextToken;
        $vendor = Vendor::create(['name' => 'Vendor API', 'is_active' => true]);
        $vehicle = Vehicle::create([
            'vendor_id' => $vendor->id,
            'plate_number' => 'MOB-001',
            'vehicle_type' => 'Dump Truck',
            'is_active' => true,
        ]);
        $driver = Driver::create([
            'vendor_id' => $vendor->id,
            'name' => 'Sopir API',
            'phone' => '08123456789',
            'is_active' => true,
        ]);
        $company = Company::create(['name' => 'PT Indah Kiat Karawang', 'is_active' => true]);
        $receiverCompany = Company::create(['name' => 'PT Penerima API', 'is_active' => true]);
        $warehouse = Warehouse::create([
            'company_id' => $company->id,
            'name' => 'Gudang API',
            'address' => 'Alamat Gudang API',
            'is_active' => true,
        ]);
        $wasteType = WasteType::create([
            'name' => 'Limbah API',
            'code' => 'MOB',
            'category' => 'Non-B3',
            'is_active' => true,
        ]);
        $origin = Location::create([
            'company_id' => $company->id,
            'warehouse_id' => $warehouse->id,
            'name' => 'WWT API',
            'address' => 'Alamat Asal API',
            'location_type' => 'asal',
            'is_active' => true,
        ]);
        $powerPlant = Location::create([
            'company_id' => $company->id,
            'name' => 'Power Plant API',
            'address' => 'Alamat Power Plant API',
            'location_type' => 'asal',
            'is_active' => true,
        ]);
        $destination = Location::create([
            'company_id' => $receiverCompany->id,
            'name' => 'Tujuan API',
            'address' => 'Alamat Tujuan API',
            'location_type' => 'tujuan',
            'is_active' => true,
        ]);
        Location::create([
            'company_id' => $receiverCompany->id,
            'name' => 'Zona Kedua API',
            'address' => 'Alamat Zona Kedua API',
            'location_type' => 'tujuan',
            'is_active' => true,
        ]);
        $payload = [
            'iml_number' => '55000100',
            'scheduled_at' => now()->addDay()->format('Y-m-d H:i:s'),
            'vendor_id' => $vendor->id,
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'waste_type_id' => $wasteType->id,
            'origin_location_id' => $origin->id,
            'destination_location_id' => $destination->id,
            'document_tonnage' => '12.500',
            'notes' => 'Dibuat melalui client mobile',
        ];

        $this->withToken($token)
            ->getJson(route('api.v1.transactions.options'))
            ->assertOk()
            ->assertJsonPath('data.vendors.0.name', 'Vendor API')
            ->assertJsonPath('data.vehicles.0.plate_number', 'MOB-001')
            ->assertJsonPath('data.vehicles.0.vehicle_type', 'Dump Truck')
            ->assertJsonMissingPath('data.vehicles.0.capacity')
            ->assertJsonMissingPath('data.vehicles.0.capacity_unit')
            ->assertJsonPath('data.drivers.0.name', 'Sopir API')
            ->assertJsonPath('data.waste_types.0.label', 'Limbah API · Non-B3')
            ->assertJsonFragment([
                'id' => $origin->id,
                'company_id' => $company->id,
                'location_type' => 'asal',
            ])
            ->assertJsonPath('data.origin_locations.0.id', $origin->id)
            ->assertJsonPath('data.origin_locations.0.label', 'PT Indah Kiat Karawang — Gudang API')
            ->assertJsonPath('data.origin_locations.1.label', 'PT Indah Kiat Karawang — Power Plant API')
            ->assertJsonFragment([
                'id' => $destination->id,
                'company_id' => $receiverCompany->id,
                'location_type' => 'tujuan',
            ])
            ->assertJsonPath('data.destination_locations.0.id', $destination->id)
            ->assertJsonPath('data.destination_locations.0.label', 'PT Penerima API')
            ->assertJsonPath('data.destination_locations.1.label', 'PT Penerima API')
            ->assertJsonMissingPath('data.warehouses');

        $created = $this->withToken($token)
            ->postJson(route('api.v1.transactions.store'), $payload)
            ->assertCreated()
            ->assertJsonPath('data.transaction.status', TransactionStatus::Scheduled->value)
            ->assertJsonPath('data.transaction.iml_number', '55000100')
            ->assertJsonPath('data.transaction.driver_id', $driver->id)
            ->assertJsonPath('data.transaction.warehouse_id', $warehouse->id)
            ->assertJsonPath('document_generation_failures', []);
        $transactionId = $created->json('data.transaction.id');
        $transaction = TransportTransaction::query()->findOrFail($transactionId);
        Storage::disk('transport_documents')->assertExists([
            'generated/'.$transaction->id.'/iml.pdf',
            'generated/'.$transaction->id.'/surat-jalan.pdf',
        ]);

        $directLoading = $this->withToken($token)
            ->postJson(route('api.v1.transactions.store'), [
                ...$payload,
                'iml_number' => '55000101',
                'origin_location_id' => $powerPlant->id,
                'warehouse_id' => null,
            ])
            ->assertCreated()
            ->assertJsonPath('data.transaction.warehouse_id', null)
            ->assertJsonPath('document_generation_failures', []);
        $directTransaction = TransportTransaction::query()->findOrFail($directLoading->json('data.transaction.id'));
        $this->assertNull($directTransaction->document_snapshot['warehouse']);
        Storage::disk('transport_documents')->assertExists([
            'generated/'.$directTransaction->id.'/iml.pdf',
            'generated/'.$directTransaction->id.'/surat-jalan.pdf',
        ]);

        $this->withToken($token)
            ->getJson(route('api.v1.transactions.show', $transaction))
            ->assertOk()
            ->assertJsonPath('data.transaction.transaction_number', $transaction->transaction_number)
            ->assertJsonStructure(['data' => ['transaction', 'timeline']]);

        $changedPayload = [
            ...$payload,
            'scheduled_at' => now()->addDays(2)->format('Y-m-d H:i:s'),
            'warehouse_id' => 999999,
            'schedule_change_reason' => 'Penyesuaian jadwal operasional',
        ];
        $this->withToken($token)
            ->putJson(route('api.v1.transactions.update', $transaction), $changedPayload)
            ->assertOk()
            ->assertJsonPath('data.transaction.iml_number', '55000100')
            ->assertJsonPath('data.transaction.warehouse_id', $warehouse->id);

        $this->withToken($token)
            ->patchJson(route('api.v1.transactions.in-transit', $transaction))
            ->assertOk()
            ->assertJsonPath('data.transaction.status', TransactionStatus::InTransit->value);

        $this->withToken($token)
            ->patchJson(route('api.v1.transactions.send-to-weighing', $transaction), [
                'arrived_at' => now('Asia/Jakarta')->subMinute()->format('Y-m-d\TH:i'),
            ])
            ->assertOk()
            ->assertJsonPath('data.transaction.status', TransactionStatus::AwaitingWeighing->value);

        $this->withToken($token)
            ->patchJson(route('api.v1.transactions.cancel', $transaction), [
                'reason' => 'Rute operasional berubah',
            ])
            ->assertUnprocessable();

        $this->assertSame(TransactionStatus::AwaitingWeighing, $transaction->fresh()->status);
    }

    public function test_mobile_transaction_api_uses_location_owners_and_rejects_invalid_roles(): void
    {
        Storage::fake('transport_documents');
        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $token = $operator->createToken('operator location rules')->plainTextToken;
        $vendor = Vendor::create(['name' => 'Vendor Lokasi API', 'is_active' => true]);
        $vehicle = Vehicle::create([
            'vendor_id' => $vendor->id,
            'plate_number' => 'LOC-001',
            'is_active' => true,
        ]);
        $driver = Driver::create([
            'vendor_id' => $vendor->id,
            'name' => 'Sopir Lokasi API',
            'phone' => '08123456789',
            'is_active' => true,
        ]);
        $owner = Company::create(['name' => 'PT Indah Kiat Karawang', 'is_active' => true]);
        $receiver = Company::create(['name' => 'PT Penerima API', 'is_active' => true]);
        $wasteType = WasteType::create([
            'name' => 'Limbah Lokasi API',
            'code' => 'LOC',
            'category' => 'Non-B3',
            'is_active' => true,
        ]);
        $validOrigin = Location::create([
            'company_id' => $owner->id,
            'name' => 'WWT',
            'address' => 'Alamat WWT',
            'location_type' => 'asal',
            'is_active' => true,
        ]);
        $validDestination = Location::create([
            'company_id' => $receiver->id,
            'name' => 'Penerima',
            'address' => 'Alamat Penerima',
            'location_type' => 'tujuan',
            'is_active' => true,
        ]);
        $wrongRoleOrigin = Location::create([
            'company_id' => $owner->id,
            'name' => 'Tujuan Saja',
            'address' => 'Alamat Tidak Valid',
            'location_type' => 'tujuan',
            'is_active' => true,
        ]);
        $wrongRoleDestination = Location::create([
            'company_id' => $receiver->id,
            'name' => 'Asal Saja',
            'address' => 'Alamat Tidak Valid',
            'location_type' => 'asal',
            'is_active' => true,
        ]);
        Location::create([
            'company_id' => $owner->id,
            'name' => 'Lokasi Asal Nonaktif',
            'address' => 'Alamat Nonaktif',
            'location_type' => 'asal',
            'is_active' => false,
        ]);
        $inactiveOwner = Company::create(['name' => 'PT Nonaktif', 'is_active' => false]);
        Location::create([
            'company_id' => $inactiveOwner->id,
            'name' => 'Lokasi Perusahaan Nonaktif',
            'address' => 'Alamat Perusahaan Nonaktif',
            'location_type' => 'asal',
            'is_active' => true,
        ]);
        $payload = [
            'iml_number' => '55000102',
            'scheduled_at' => now()->addDay()->format('Y-m-d H:i:s'),
            'vendor_id' => $vendor->id,
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'waste_type_id' => $wasteType->id,
            'origin_location_id' => $validOrigin->id,
            'destination_location_id' => $validDestination->id,
        ];

        $options = $this->withToken($token)
            ->getJson(route('api.v1.transactions.options'))
            ->assertOk();
        $this->assertSame(
            [$validOrigin->id, $wrongRoleDestination->id],
            array_column($options->json('data.origin_locations'), 'id'),
        );
        $this->assertSame(
            [$wrongRoleOrigin->id, $validDestination->id],
            array_column($options->json('data.destination_locations'), 'id'),
        );
        $this->assertArrayNotHasKey('address', $options->json('data.origin_locations.0'));
        $this->assertArrayNotHasKey('address', $options->json('data.destination_locations.0'));

        foreach ([
            [['origin_location_id' => $wrongRoleOrigin->id], 'origin_location_id'],
            [['destination_location_id' => $wrongRoleDestination->id], 'destination_location_id'],
        ] as [$changes, $field]) {
            $this->withToken($token)
                ->postJson(route('api.v1.transactions.store'), [...$payload, ...$changes])
                ->assertUnprocessable()
                ->assertJsonValidationErrors($field);
        }

        $this->withToken($token)
            ->postJson(route('api.v1.transactions.store'), [
                ...$payload,
                'iml_number' => '55000104',
            ])
            ->assertCreated();

        $this->withToken($token)
            ->postJson(route('api.v1.transactions.store'), [
                ...$payload,
                'iml_number' => '55000103',
            ])
            ->assertCreated()
            ->assertJsonPath('data.transaction.warehouse_id', null);
    }

    public function test_mobile_document_api_uploads_previews_replaces_archives_and_verifies_documents(): void
    {
        Storage::fake('transport_documents');

        $operator = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $operatorToken = $operator->createToken('operator mobile documents')->plainTextToken;
        $supervisor = User::factory()->create([
            'role' => Role::Supervisor,
            'is_active' => true,
        ]);
        $supervisorToken = $supervisor->createToken('supervisor mobile documents')->plainTextToken;

        $vendor = Vendor::create(['name' => 'Vendor Dokumen API', 'is_active' => true]);
        $vehicle = Vehicle::create([
            'vendor_id' => $vendor->id,
            'plate_number' => 'DOC-001',
            'is_active' => true,
        ]);
        $wasteType = WasteType::create([
            'name' => 'Limbah Dokumen API',
            'code' => 'DOC',
            'category' => 'Non-B3',
            'is_active' => true,
        ]);
        $originCompany = Company::create(['name' => 'PT Asal Dokumen API', 'is_active' => true]);
        $destinationCompany = Company::create(['name' => 'PT Tujuan Dokumen API', 'is_active' => true]);
        $origin = Location::create([
            'company_id' => $originCompany->id,
            'name' => 'Asal Dokumen API',
            'location_type' => 'asal',
            'is_active' => true,
        ]);
        $destination = Location::create([
            'company_id' => $destinationCompany->id,
            'name' => 'Tujuan Dokumen API',
            'location_type' => 'tujuan',
            'is_active' => true,
        ]);
        $transaction = app(TransportWorkflow::class)->createTransaction([
            'iml_number' => '55000101',
            'scheduled_at' => now()->addDay()->format('Y-m-d H:i:s'),
            'vendor_id' => $vendor->id,
            'vehicle_id' => $vehicle->id,
            'waste_type_id' => $wasteType->id,
            'origin_location_id' => $origin->id,
            'destination_location_id' => $destination->id,
            'document_tonnage' => '1.000',
            'notes' => null,
        ], $operator);

        $uploaded = $this->withToken($operatorToken)
            ->post(route('api.v1.transactions.documents.store', $transaction), [
                'document_type' => 'Surat Jalan',
                'document' => UploadedFile::fake()->createWithContent(
                    'surat-jalan.pdf',
                    "%PDF-1.4\nwaybill version one\n%%EOF",
                ),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.document.document_type', 'Surat Jalan')
            ->assertJsonPath('data.document.verification_status', 'pending');
        $firstDocumentId = $uploaded->json('data.document.id');
        $firstDocument = $transaction->documents()->findOrFail($firstDocumentId);
        Storage::disk('transport_documents')->assertExists($firstDocument->storage_path);

        $this->withToken($operatorToken)
            ->get(route('api.v1.transactions.documents.preview', [$transaction, $firstDocument]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->withToken($operatorToken)
            ->get(route('api.v1.transactions.documents.download', [$transaction, $firstDocument]))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        Auth::forgetGuards();
        $this->withToken($supervisorToken)
            ->patchJson(route('api.v1.transactions.documents.verify', [$transaction, $firstDocument]), [
                'decision' => 'verified',
            ])
            ->assertOk()
            ->assertJsonPath('data.document.verification_status', 'verified');

        Auth::forgetGuards();
        $replacement = $this->withToken($operatorToken)
            ->post(route('api.v1.transactions.documents.replace', [$transaction, $firstDocument]), [
                'document' => UploadedFile::fake()->createWithContent(
                    'surat-jalan-revisi.pdf',
                    "%PDF-1.4\nwaybill version two\n%%EOF",
                ),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.document.verification_status', 'pending');
        $secondDocumentId = $replacement->json('data.document.id');
        $secondDocument = $transaction->documents()->findOrFail($secondDocumentId);

        $detail = $this->withToken($operatorToken)
            ->getJson(route('api.v1.transactions.show', $transaction))
            ->assertOk();
        $this->assertSame(1, $detail->json('data.transaction.documents.0.version'));
        $this->assertFalse($detail->json('data.transaction.documents.0.is_latest'));
        $this->assertSame(2, $detail->json('data.transaction.documents.1.version'));
        $this->assertTrue($detail->json('data.transaction.documents.1.is_latest'));

        $archived = $this->withToken($operatorToken)
            ->deleteJson(route('api.v1.transactions.documents.archive', [$transaction, $secondDocument]))
            ->assertOk()
            ->assertJsonPath('data.document.id', $secondDocumentId);
        $this->assertIsString($archived->json('data.document.archived_at'));
        Storage::disk('transport_documents')->assertExists($secondDocument->storage_path);

        Auth::forgetGuards();
        $this->withToken($operatorToken)
            ->patchJson(route('api.v1.transactions.documents.verify', [$transaction, $secondDocument]), [
                'decision' => 'verified',
            ])
            ->assertForbidden();
    }

    public function test_web_login_pages_and_session_authentication_remain_available(): void
    {
        $user = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
            'password' => 'Workspace-password-123',
        ]);

        $this->get('/masuk')->assertOk();
        $this->get('/admin')->assertOk();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'Workspace-password-123',
        ])->assertRedirect(route('dashboard'));
    }
}
