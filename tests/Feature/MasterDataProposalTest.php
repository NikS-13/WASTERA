<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AccessPermission;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\MasterDataProposal;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorRate;
use App\Models\WasteType;
use App\Notifications\MasterDataProposalSubmitted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterDataProposalTest extends TestCase
{
    use RefreshDatabase;

    public function test_location_add_proposals_require_an_active_company(): void
    {
        User::factory()->create(['role' => Role::Admin, 'is_active' => true]);
        $operator = User::factory()->create(['role' => Role::Operational, 'is_active' => true]);

        $this->actingAs($operator, 'web')
            ->from(route('operasional.master-data-proposals.create'))
            ->post(route('operasional.master-data-proposals.store'), [
                'category' => 'locations',
                'type' => 'add',
                'proposed_data' => [
                    'location_type' => 'tujuan',
                    'address' => 'Alamat tujuan',
                ],
                'reason' => 'Lokasi tujuan belum tersedia untuk pengajuan pengangkutan.',
            ])
            ->assertSessionHasErrors('proposed_data.company_id');

        $this->assertDatabaseMissing('master_data_proposals', ['category' => 'locations']);
    }

    public function test_location_add_proposals_require_a_manual_full_address(): void
    {
        User::factory()->create(['role' => Role::Admin, 'is_active' => true]);
        $operator = User::factory()->create(['role' => Role::Operational, 'is_active' => true]);
        $company = Company::query()->create(['name' => 'Perusahaan Penerima', 'is_active' => true]);

        $this->actingAs($operator, 'web')
            ->from(route('operasional.master-data-proposals.create'))
            ->post(route('operasional.master-data-proposals.store'), [
                'category' => 'locations',
                'type' => 'add',
                'proposed_data' => [
                    'company_id' => $company->getKey(),
                    'location_type' => 'tujuan',
                    'address' => '',
                ],
                'reason' => 'Alamat lokasi penerima perlu dilengkapi.',
            ])
            ->assertSessionHasErrors([
                'proposed_data.address' => 'Alamat lengkap lokasi wajib diisi.',
            ]);

        $this->assertDatabaseMissing('master_data_proposals', ['category' => 'locations']);
    }

    public function test_material_proposals_allow_same_name_in_another_classification_only(): void
    {
        User::factory()->create(['role' => Role::Admin, 'is_active' => true]);
        $operator = User::factory()->create(['role' => Role::Operational, 'is_active' => true]);
        WasteType::query()->create([
            'name' => 'Bottom Fly Ash',
            'category' => 'B3',
            'is_active' => true,
        ]);

        $this->actingAs($operator, 'web')
            ->post(route('operasional.master-data-proposals.store'), [
                'category' => 'waste-types',
                'type' => 'add',
                'proposed_data' => ['name' => 'Bottom Fly Ash', 'category' => 'B3'],
                'reason' => 'Material dengan klasifikasi yang sama sudah tersedia.',
            ])
            ->assertSessionHasErrors('proposed_data.name');

        $this->post(route('operasional.master-data-proposals.store'), [
            'category' => 'waste-types',
            'type' => 'add',
            'proposed_data' => ['name' => 'Bottom Fly Ash', 'category' => 'Non-B3'],
            'reason' => 'Material ini memiliki klasifikasi yang berbeda.',
        ])->assertRedirect(route('operasional.master-data-proposals.index'));

        $this->assertDatabaseHas('master_data_proposals', [
            'category' => 'waste-types',
            'status' => 'pending',
        ]);
    }

    public function test_vendor_rate_proposals_reject_overlapping_periods_and_inactive_materials(): void
    {
        User::factory()->create(['role' => Role::Admin, 'is_active' => true]);
        $operator = User::factory()->create(['role' => Role::Operational, 'is_active' => true]);
        $vendor = Vendor::query()->create(['name' => 'Vendor Proposal Tarif', 'is_active' => true]);
        $activeMaterial = WasteType::query()->create([
            'name' => 'Material Proposal Aktif',
            'category' => 'B3',
            'is_active' => true,
        ]);
        $inactiveMaterial = WasteType::query()->create([
            'name' => 'Material Proposal Nonaktif',
            'category' => 'Non-B3',
            'is_active' => false,
        ]);
        VendorRate::query()->create([
            'vendor_id' => $vendor->getKey(),
            'waste_type_id' => $activeMaterial->getKey(),
            'rate' => 150000,
            'effective_from' => '2026-01-01',
            'is_active' => true,
        ]);

        $this->actingAs($operator, 'web')
            ->from(route('operasional.master-data-proposals.create'))
            ->post(route('operasional.master-data-proposals.store'), [
                'category' => 'vendor-rates',
                'type' => 'add',
                'proposed_data' => [
                    'vendor_id' => $vendor->getKey(),
                    'waste_type_id' => $activeMaterial->getKey(),
                    'rate' => '175000',
                    'effective_from' => '2026-02-01',
                ],
                'reason' => 'Tarif baru ini menggantikan periode tarif yang masih berlaku.',
            ])
            ->assertSessionHasErrors('proposed_data.effective_from');

        $this->post(route('operasional.master-data-proposals.store'), [
            'category' => 'vendor-rates',
            'type' => 'add',
            'proposed_data' => [
                'vendor_id' => $vendor->getKey(),
                'waste_type_id' => $inactiveMaterial->getKey(),
                'rate' => '175000',
                'effective_from' => '2027-01-01',
            ],
            'reason' => 'Material sudah dinonaktifkan dalam master data.',
        ])->assertSessionHasErrors('proposed_data.waste_type_id');

        $this->assertDatabaseMissing('master_data_proposals', ['category' => 'vendor-rates']);
        $this->assertDatabaseCount('vendor_rates', 1);
    }

    public function test_operational_user_can_submit_and_only_view_own_reference_data_proposals(): void
    {
        $administrator = User::factory()->create(['role' => Role::Admin, 'is_active' => true]);
        $operator = User::factory()->create(['role' => Role::Operational, 'is_active' => true]);
        $otherOperator = User::factory()->create(['role' => Role::Operational, 'is_active' => true]);

        $this->actingAs($operator, 'web')
            ->get(route('operasional.master-data-proposals.create'))
            ->assertOk()
            ->assertSee('Buat Pengajuan Data Referensi');

        $this->post(route('operasional.master-data-proposals.store'), [
            'category' => 'vendors',
            'type' => 'add',
            'proposed_data' => [
                'name' => 'Vendor Pengajuan',
                'contact_name' => 'Kontak Operasional',
                'email' => 'vendor@example.test',
            ],
            'reason' => 'Vendor ini belum tersedia untuk pencatatan pengangkutan.',
        ])->assertRedirect(route('operasional.master-data-proposals.index'));

        $proposal = MasterDataProposal::query()->sole();

        $this->assertSame($operator->id, $proposal->submitted_by);
        $this->assertSame('pending', $proposal->status);
        $this->assertNull($proposal->processed_at);
        $this->assertDatabaseMissing('vendors', ['name' => 'Vendor Pengajuan']);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $administrator->id,
            'type' => MasterDataProposalSubmitted::class,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'master_data_proposal.submitted',
            'subject_id' => $proposal->id,
            'user_id' => $operator->id,
        ]);

        $this->get(route('operasional.master-data-proposals.index'))
            ->assertOk()
            ->assertSee('Vendor')
            ->assertSee('Menunggu Persetujuan');
        $this->actingAs($otherOperator, 'web')
            ->get(route('operasional.master-data-proposals.show', $proposal))
            ->assertNotFound();

        $this->actingAs($operator, 'web')
            ->get('/internal/operasional/master-data/vendors')
            ->assertNotFound();
    }

    public function test_administrator_can_approve_and_process_a_proposal_once_into_master_data(): void
    {
        $administrator = User::factory()->create(['role' => Role::Admin, 'is_active' => true]);
        $operator = User::factory()->create(['role' => Role::Operational, 'is_active' => true]);
        $proposal = $this->submitVendorProposal($operator);

        $this->actingAs($administrator, 'admin')
            ->get(route('admin.master-data-proposals.index'))
            ->assertOk()
            ->assertSee('Vendor');

        $this->get(route('admin.master-data-proposals.show', $proposal))
            ->assertOk()
            ->assertSee('Vendor Baru');

        $this->actingAs($administrator, 'admin')
            ->patch(route('admin.master-data-proposals.approve', $proposal), [
                'decision_reason' => 'Informasi telah diperiksa.',
            ])
            ->assertSessionHasNoErrors();

        $proposal->refresh();
        $this->assertSame('approved', $proposal->status);
        $this->assertSame($administrator->id, $proposal->reviewed_by);
        $this->assertNotNull($proposal->reviewed_at);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'master_data_proposal.approved',
            'subject_id' => $proposal->id,
            'user_id' => $administrator->id,
        ]);
        $this->assertDatabaseMissing('vendors', ['name' => 'Vendor Baru']);

        $this->post(route('admin.master-data-proposals.process', $proposal))
            ->assertSessionHasNoErrors();

        $proposal->refresh();
        $vendor = Vendor::query()->where('name', 'Vendor Baru')->sole();
        $this->assertSame('approved', $proposal->status);
        $this->assertNotNull($proposal->processed_at);
        $this->assertSame('vendors', $proposal->processed_resource);
        $this->assertSame($vendor->id, $proposal->processed_record_id);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'master_data_proposal.processed',
            'subject_id' => $proposal->id,
            'user_id' => $administrator->id,
        ]);
        $this->post(route('admin.master-data-proposals.process', $proposal))
            ->assertSessionHasErrors('proposal');
        $this->assertSame(1, Vendor::query()->where('name', 'Vendor Baru')->count());
    }

    public function test_rejecting_a_proposal_requires_a_reason_and_is_audited(): void
    {
        $administrator = User::factory()->create(['role' => Role::Admin, 'is_active' => true]);
        $operator = User::factory()->create(['role' => Role::Operational, 'is_active' => true]);
        $proposal = $this->submitVendorProposal($operator);

        $this->actingAs($administrator, 'admin')
            ->patch(route('admin.master-data-proposals.reject', $proposal), ['decision_reason' => ''])
            ->assertSessionHasErrors('decision_reason');

        $this->assertSame('pending', $proposal->fresh()->status);

        $this->patch(route('admin.master-data-proposals.reject', $proposal), [
            'decision_reason' => 'Data kontak belum dapat diverifikasi.',
        ])->assertSessionHasNoErrors();

        $proposal->refresh();
        $this->assertSame('rejected', $proposal->status);
        $this->assertSame('Data kontak belum dapat diverifikasi.', $proposal->decision_reason);
        $this->assertSame(1, AuditLog::query()->where('event', 'master_data_proposal.rejected')->where('subject_id', $proposal->id)->count());

        $this->post(route('admin.master-data-proposals.process', $proposal))
            ->assertSessionHasErrors('proposal');
        $this->assertDatabaseMissing('vendors', ['name' => 'Vendor Baru']);
    }

    public function test_update_proposals_only_apply_fields_the_operator_filled_in(): void
    {
        $administrator = User::factory()->create(['role' => Role::Admin, 'is_active' => true]);
        $operator = User::factory()->create(['role' => Role::Operational, 'is_active' => true]);
        $vendor = Vendor::query()->create([
            'name' => 'Vendor Lama',
            'contact_name' => 'Kontak Lama',
            'is_active' => true,
        ]);

        $this->actingAs($operator, 'web')
            ->post(route('operasional.master-data-proposals.store'), [
                'category' => 'vendors',
                'type' => 'update',
                'target_id' => $vendor->id,
                'proposed_data' => ['contact_name' => ''],
                'reason' => 'Informasi kontak perlu diperbarui.',
            ])
            ->assertSessionHasErrors('proposed_data');

        $this->post(route('operasional.master-data-proposals.store'), [
            'category' => 'vendors',
            'type' => 'update',
            'target_id' => $vendor->id,
            'proposed_data' => [
                'name' => '',
                'contact_name' => 'Kontak Baru',
                'email' => '',
            ],
            'reason' => 'Informasi kontak perlu diperbarui.',
        ])->assertRedirect(route('operasional.master-data-proposals.index'));

        $proposal = MasterDataProposal::query()->sole();
        $this->assertSame(['contact_name' => 'Kontak Baru'], $proposal->proposed_data);

        $this->actingAs($administrator, 'admin')
            ->patch(route('admin.master-data-proposals.approve', $proposal))
            ->assertSessionHasNoErrors();
        $this->post(route('admin.master-data-proposals.process', $proposal))
            ->assertSessionHasNoErrors();

        $this->assertSame('Vendor Lama', $vendor->fresh()->name);
        $this->assertSame('Kontak Baru', $vendor->fresh()->contact_name);
    }

    public function test_administrator_can_process_each_supported_master_data_category(): void
    {
        $administrator = User::factory()->create(['role' => Role::Admin, 'is_active' => true]);
        $operator = User::factory()->create(['role' => Role::Operational, 'is_active' => true]);
        $vendor = Vendor::query()->create(['name' => 'Vendor Referensi', 'is_active' => true]);
        $company = Company::query()->create(['name' => 'Perusahaan Referensi', 'is_active' => true]);
        $wasteType = WasteType::query()->create([
            'name' => 'Limbah Referensi',
            'category' => 'Non-B3',
            'is_active' => true,
        ]);
        $proposals = [
            [
                'category' => 'vendors',
                'proposed_data' => ['name' => 'Vendor Pengajuan Semua Kategori'],
            ],
            [
                'category' => 'vehicles',
                'proposed_data' => [
                    'vendor_id' => $vendor->id,
                    'vehicle_type' => 'Dump Truck',
                    'plate_number' => 'B 1234 ABC',
                ],
            ],
            [
                'category' => 'locations',
                'proposed_data' => [
                    'company_id' => $company->id,
                    'location_type' => 'tujuan',
                    'address' => 'Alamat lokasi pengajuan',
                ],
            ],
            [
                'category' => 'waste-types',
                'proposed_data' => ['name' => 'Jenis Limbah Pengajuan', 'category' => 'B3'],
            ],
            [
                'category' => 'vendor-rates',
                'proposed_data' => [
                    'vendor_id' => $vendor->id,
                    'waste_type_id' => $wasteType->id,
                    'rate' => '125000.00',
                    'effective_from' => now()->toDateString(),
                ],
            ],
        ];

        foreach ($proposals as $proposalData) {
            $this->actingAs($operator, 'web')
                ->post(route('operasional.master-data-proposals.store'), [
                    ...$proposalData,
                    'type' => 'add',
                    'reason' => 'Data referensi ini diperlukan untuk proses operasional.',
                ])
                ->assertRedirect(route('operasional.master-data-proposals.index'));

            $proposal = MasterDataProposal::query()->latest('id')->firstOrFail();
            $this->actingAs($administrator, 'admin')
                ->patch(route('admin.master-data-proposals.approve', $proposal))
                ->assertSessionHasNoErrors();
            $this->post(route('admin.master-data-proposals.process', $proposal))
                ->assertSessionHasNoErrors();

            $this->assertNotNull($proposal->fresh()->processed_at);
        }

        $this->assertDatabaseHas('vendors', ['name' => 'Vendor Pengajuan Semua Kategori']);
        $this->assertDatabaseHas('vehicles', ['plate_number' => 'B 1234 ABC']);
        $this->assertDatabaseHas('locations', [
            'company_id' => $company->id,
            'name' => '',
            'location_type' => 'tujuan',
        ]);
        $this->assertDatabaseHas('waste_types', ['name' => 'Jenis Limbah Pengajuan', 'category' => 'B3']);
        $this->assertDatabaseHas('vendor_rates', [
            'vendor_id' => $vendor->id,
            'waste_type_id' => $wasteType->id,
            'rate' => 125000,
        ]);
    }

    public function test_only_administrators_can_manage_master_data_or_review_proposals(): void
    {
        $operator = User::factory()->create(['role' => Role::Operational, 'is_active' => true]);

        $this->actingAs($operator, 'admin')
            ->get('/admin/master-data/vendors')
            ->assertForbidden();

        $this->get('/admin/pengajuan-data')
            ->assertForbidden();

        $this->assertFalse($operator->fresh()->hasPermission('master-data.manage'));
        $this->assertTrue($operator->fresh()->hasPermission('master-data.proposals.submit'));
        $this->assertFalse(AccessPermission::query()->where('key', 'master-data.proposals.create')->exists());
    }

    private function submitVendorProposal(User $operator): MasterDataProposal
    {
        $this->actingAs($operator, 'web')
            ->post(route('operasional.master-data-proposals.store'), [
                'category' => 'vendors',
                'type' => 'add',
                'proposed_data' => ['name' => 'Vendor Baru'],
                'reason' => 'Vendor baru diperlukan untuk pengangkutan.',
            ])
            ->assertRedirect(route('operasional.master-data-proposals.index'));

        return MasterDataProposal::query()->latest('id')->firstOrFail();
    }
}
