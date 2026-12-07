<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\TransactionStatus;
use App\Models\AccessPermission;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\TransportDocument;
use App\Models\TransportTransaction;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Models\VendorBankAccount;
use App\Models\VendorInvoice;
use App\Models\VendorRate;
use App\Models\WasteType;
use App\Models\WeighingRecord;
use App\Services\XenditPayoutGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VendorInvoiceWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('transport_documents');
    }

    public function test_invoice_can_only_be_created_after_transport_is_complete(): void
    {
        [$operator, , , $firstTransaction, $secondTransaction] = $this->createFixture();
        $firstTransaction->update(['status' => TransactionStatus::Scheduled]);

        $this->actingAs($operator, 'web')
            ->get(route('transactions.invoices.create', $firstTransaction))
            ->assertForbidden();

        $firstTransaction->update(['status' => TransactionStatus::Approved]);
        $secondTransaction->update(['status' => TransactionStatus::Scheduled]);

        $this->get(route('transactions.invoices.create', $firstTransaction))
            ->assertOk()
            ->assertSee($firstTransaction->transaction_number)
            ->assertDontSee($secondTransaction->transaction_number);

        $this->get(route('transactions.create', ['modal_frame' => '1']))
            ->assertOk()
            ->assertSee('name="scheduled_at"', false)
            ->assertDontSee('data-internal-modal-frame', false);
    }

    public function test_invoice_total_comes_from_the_server_calculated_vendor_tariff(): void
    {
        [$operator, $supervisor, $vendor, $transaction] = $this->createFixture();
        $weighing = $transaction->currentWeighing;
        $weighing->update([
            'tare_weight' => '3000.000',
            'gross_weight' => '8000.000',
            'net_weight' => '5000.000',
        ]);
        Approval::query()
            ->where('weighing_record_id', $weighing->id)
            ->update(['actual_tonnage' => '5000.000']);
        $rate = VendorRate::create([
            'vendor_id' => $vendor->id,
            'waste_type_id' => $transaction->waste_type_id,
            'rate' => '150000.00',
            'effective_from' => today()->subDay()->toDateString(),
            'effective_to' => null,
            'is_active' => true,
        ]);

        $this->actingAs($operator, 'web')
            ->get(route('transactions.invoices.create', $transaction))
            ->assertOk()
            ->assertSee('name="vendor_rate_ids['.$transaction->id.']"', false)
            ->assertDontSee('name="official_invoice_amount"', false)
            ->assertDontSee('name="allocations[', false)
            ->assertDontSee('name="service_costs[', false)
            ->assertDontSee('Rincian Perhitungan Tarif')
            ->assertSee('data-grand-total', false)
            ->assertSee('<th>Total tagihan</th>', false)
            ->assertSee('data-transaction-total', false)
            ->assertSee('Tara (kg)')
            ->assertSee('Bruto (kg)')
            ->assertSee('Netto (kg)')
            ->assertSee('Simpan Tagihan')
            ->assertSee('min="'.today('Asia/Jakarta')->toDateString().'"', false)
            ->assertSee('3.000 kg')
            ->assertSee('8.000 kg')
            ->assertSee('5.000 kg')
            ->assertSee('data-net-weight="5000.000"', false)
            ->assertSee('Rp150.000/ton')
            ->assertSee('Tanggal tagihan')
            ->assertDontSee('name="invoice_date"', false);

        $this->post(route('transactions.invoices.store', $transaction), [
            'invoice_number' => 'INV-MASTER-RATE',
            'invoice_document' => $this->invoiceDocumentUpload('invoice-master-rate.pdf'),
            'transaction_ids' => [$transaction->id],
            'vendor_rate_ids' => [$transaction->id => $rate->id],
            'official_invoice_amount' => '700000',
            'calculated_total' => '1',
        ])
            ->assertSessionHasErrors(['official_invoice_amount', 'calculated_total']);

        $this->post(route('transactions.invoices.store', $transaction), [
            'invoice_number' => 'INV-PAST-DUE',
            'invoice_document' => $this->invoiceDocumentUpload('invoice-past-due.pdf'),
            'due_date' => today('Asia/Jakarta')->subDay()->toDateString(),
            'transaction_ids' => [$transaction->id],
            'vendor_rate_ids' => [$transaction->id => $rate->id],
        ])
            ->assertSessionHasErrors([
                'due_date' => 'Tanggal jatuh tempo harus hari ini atau setelahnya.',
            ]);
        $this->assertDatabaseMissing('vendor_invoices', ['invoice_number' => 'INV-PAST-DUE']);

        $this->followingRedirects()
            ->withHeaders([
                'Accept' => 'text/html',
                'X-Requested-With' => 'XMLHttpRequest',
            ])
            ->post(route('transactions.invoices.store', $transaction), [
                'invoice_number' => 'INV-MASTER-RATE',
                'invoice_document' => $this->invoiceDocumentUpload('invoice-master-rate.pdf'),
                'due_date' => today('Asia/Jakarta')->toDateString(),
                'transaction_ids' => [$transaction->id],
                'vendor_rate_ids' => [$transaction->id => $rate->id],
            ])
            ->assertOk()
            ->assertSee('Invoice tagihan dan Grand Total berdasarkan tarif vendor berhasil dicatat.')
            ->assertSessionHasNoErrors();

        $invoice = VendorInvoice::query()->where('invoice_number', 'INV-MASTER-RATE')->firstOrFail();
        $this->assertSame(today('Asia/Jakarta')->toDateString(), $invoice->invoice_date->toDateString());
        $this->assertSame(today('Asia/Jakarta')->toDateString(), $invoice->due_date->toDateString());
        $this->assertSame('750000.00', $invoice->total_amount);

        $this->put(route('transactions.invoices.update', [$transaction, $invoice]), [
            'status' => 'received',
            'due_date' => today('Asia/Jakarta')->subDay()->toDateString(),
        ])->assertSessionHasErrors([
            'due_date' => 'Tanggal jatuh tempo harus hari ini atau setelahnya.',
        ]);
        $this->assertSame(today('Asia/Jakarta')->toDateString(), $invoice->fresh()->due_date->toDateString());

        $pivot = DB::table('vendor_invoice_transactions')
            ->where('vendor_invoice_id', $invoice->id)
            ->where('transport_transaction_id', $transaction->id)
            ->first();
        $this->assertNotNull($pivot);
        $this->assertEquals(5000, (float) $pivot->net_weight);
        $this->assertNull($pivot->billed_amount);
        $this->assertNull($pivot->service_cost);
        $audit = AuditLog::query()
            ->where('subject_type', $invoice->getMorphClass())
            ->where('subject_id', $invoice->id)
            ->where('event', 'vendor_invoice.recorded')
            ->firstOrFail();
        $this->assertSame(
            '750000.00',
            $audit->properties['tariff_calculations'][$transaction->id]['calculated_amount'],
        );
        $this->assertSame($rate->id, $audit->properties['tariff_calculations'][$transaction->id]['vendor_rate_id']);
        $this->actingAs($supervisor, 'web')
            ->get(route('reports.invoices.index', ['vendor_id' => $vendor->id]))
            ->assertOk()
            ->assertSee('Perhitungan tarif (referensi): Rp750.000,00')
            ->assertSee('Alokasi historis: tidak dicatat per transaksi')
            ->assertSee('Rp 750.000,00');

        $this->actingAs($operator, 'web');
        $this->get(route('transactions.invoices.edit', [$transaction, $invoice]))
            ->assertOk()
            ->assertSee('Perhitungan tarif (referensi)')
            ->assertSee('Rp750.000')
            ->assertSee('750.000,00')
            ->assertSee(
                'name="due_date" type="date" min="'.today('Asia/Jakarta')->toDateString().'" value="'.$invoice->due_date->toDateString().'"',
                false,
            );
    }

    public function test_invoice_creation_rejects_rate_for_another_vendor_material_or_period(): void
    {
        [$operator, , $vendor, $transaction] = $this->createFixture();
        $otherVendor = Vendor::create(['name' => 'Vendor Tarif Lain', 'is_active' => true]);
        $otherMaterial = WasteType::create([
            'name' => 'Material Tarif Lain',
            'code' => 'INV-LAIN',
            'category' => 'Non-B3',
            'is_active' => true,
        ]);
        $invalidRates = [
            VendorRate::create([
                'vendor_id' => $otherVendor->id,
                'waste_type_id' => $transaction->waste_type_id,
                'rate' => '150000.00',
                'effective_from' => today()->subDay()->toDateString(),
                'is_active' => true,
            ]),
            VendorRate::create([
                'vendor_id' => $vendor->id,
                'waste_type_id' => $otherMaterial->id,
                'rate' => '150000.00',
                'effective_from' => today()->subDay()->toDateString(),
                'is_active' => true,
            ]),
            VendorRate::create([
                'vendor_id' => $vendor->id,
                'waste_type_id' => $transaction->waste_type_id,
                'rate' => '150000.00',
                'effective_from' => today()->addDay()->toDateString(),
                'is_active' => true,
            ]),
        ];

        $this->actingAs($operator, 'web');

        foreach ($invalidRates as $index => $invalidRate) {
            $this->post(route('transactions.invoices.store', $transaction), [
                'invoice_number' => 'INV-RATE-TIDAK-VALID-'.$index,
                'invoice_document' => $this->invoiceDocumentUpload('invoice-invalid-rate-'.$index.'.pdf'),
                'transaction_ids' => [$transaction->id],
                'vendor_rate_ids' => [$transaction->id => $invalidRate->id],
            ])->assertSessionHasErrors('vendor_rate_ids.'.$transaction->id);
        }

        $this->assertDatabaseCount('vendor_invoices', 0);
    }

    public function test_mixed_material_invoice_calculates_each_line_and_grand_total_from_verified_weights(): void
    {
        Storage::fake('transport_documents');
        [$operator, $supervisor, $vendor, $sludgeTransaction, $ashTransaction] = $this->createFixture();
        $ash = WasteType::create([
            'name' => 'Ash',
            'code' => 'INV-ASH',
            'category' => 'Non-B3',
            'is_active' => true,
        ]);
        $sludgeTransaction->wasteType()->update(['name' => 'Sludge']);
        $ashTransaction->update(['waste_type_id' => $ash->id]);
        $this->setVerifiedWeight($sludgeTransaction, $supervisor, '3000.000', '8000.000');
        $this->setVerifiedWeight($ashTransaction, $supervisor, '2000.000', '10000.000');
        $thirdTransaction = $this->replicateReadyTransaction($sludgeTransaction, $operator, $supervisor, 'TRX-INVOICE-003');
        $this->setVerifiedWeight($thirdTransaction, $supervisor, '1000.000', '4000.000');

        $sludgeRate = VendorRate::create([
            'vendor_id' => $vendor->id,
            'waste_type_id' => $sludgeTransaction->waste_type_id,
            'rate' => '150000.00',
            'effective_from' => today()->subDay()->toDateString(),
            'effective_to' => null,
            'is_active' => true,
        ]);
        $ashRate = VendorRate::create([
            'vendor_id' => $vendor->id,
            'waste_type_id' => $ash->id,
            'rate' => '100000.00',
            'effective_from' => today()->subDay()->toDateString(),
            'effective_to' => null,
            'is_active' => true,
        ]);

        $this->actingAs($operator, 'web')
            ->get(route('transactions.invoices.create', $sludgeTransaction))
            ->assertOk()
            ->assertSee('Sludge')
            ->assertSee('Ash')
            ->assertSee('name="vendor_rate_ids['.$sludgeTransaction->id.']"', false)
            ->assertSee('name="vendor_rate_ids['.$ashTransaction->id.']"', false)
            ->assertSee('Bruto − Tara = Netto')
            ->assertSee('Netto ÷ 1.000 = tonase');

        $this->post(route('transactions.invoices.store', $sludgeTransaction), [
            'invoice_number' => 'INV-MULTI-MATERIAL-001',
            'invoice_document' => $this->invoiceDocumentUpload('invoice-multi-material.pdf'),
            'transaction_ids' => [$sludgeTransaction->id, $ashTransaction->id, $thirdTransaction->id],
            'vendor_rate_ids' => [
                $sludgeTransaction->id => $sludgeRate->id,
                $ashTransaction->id => $ashRate->id,
                $thirdTransaction->id => $sludgeRate->id,
            ],
            'calculated_total' => '1',
        ])->assertSessionHasErrors('calculated_total');

        $this->post(route('transactions.invoices.store', $sludgeTransaction), [
            'invoice_number' => 'INV-MULTI-MATERIAL-001',
            'invoice_document' => $this->invoiceDocumentUpload('invoice-multi-material.pdf'),
            'transaction_ids' => [$sludgeTransaction->id, $ashTransaction->id, $thirdTransaction->id],
            'vendor_rate_ids' => [
                $sludgeTransaction->id => $sludgeRate->id,
                $ashTransaction->id => $ashRate->id,
                $thirdTransaction->id => $sludgeRate->id,
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $invoice = VendorInvoice::query()->where('invoice_number', 'INV-MULTI-MATERIAL-001')->firstOrFail();
        $this->assertSame('2000000.00', $invoice->total_amount);
        $this->assertSame(3, $invoice->transactions()->count());
        $this->assertEquals(750000, (float) $invoice->transactions()->whereKey($sludgeTransaction->id)->firstOrFail()->pivot->tariff_calculated_amount);
        $this->assertEquals(800000, (float) $invoice->transactions()->whereKey($ashTransaction->id)->firstOrFail()->pivot->tariff_calculated_amount);
        $this->assertEquals(450000, (float) $invoice->transactions()->whereKey($thirdTransaction->id)->firstOrFail()->pivot->tariff_calculated_amount);

        $this->put(route('transactions.invoices.update', [$sludgeTransaction, $invoice]), [
            'status' => 'received',
            'total_amount' => '1',
            'allocations' => [
                $sludgeTransaction->id => '1',
                $ashTransaction->id => '1',
                $thirdTransaction->id => '1',
            ],
        ])->assertSessionHasErrors(['total_amount', 'allocations']);
        $this->assertSame('2000000.00', $invoice->fresh()->total_amount);

        $summary = $this->get(route('vendor-invoices.summary.download', $invoice))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $summary->getContent());
    }

    public function test_vendor_invoice_document_is_required_and_previous_versions_remain_available(): void
    {
        [$operator, , , $transaction] = $this->createFixture();
        $this->actingAs($operator, 'web');

        $invoiceData = [
            'invoice_number' => 'INV-DOCUMENT-VERSIONS',
            'transaction_ids' => [$transaction->id],
            'vendor_rate_ids' => [$transaction->id => $this->fixtureRateId($transaction)],
        ];

        $this->post(route('transactions.invoices.store', $transaction), $invoiceData)
            ->assertSessionHasErrors('invoice_document');
        $this->assertDatabaseMissing('vendor_invoices', ['invoice_number' => 'INV-DOCUMENT-VERSIONS']);

        $this->post(route('transactions.invoices.store', $transaction), [
            ...$invoiceData,
            'invoice_document' => $this->invoiceDocumentUpload('invoice-asli-vendor.pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $invoice = VendorInvoice::query()->where('invoice_number', 'INV-DOCUMENT-VERSIONS')->firstOrFail();
        $firstVersion = $invoice->documentVersions()->firstOrFail();
        Storage::disk('transport_documents')->assertExists($firstVersion->storage_path);
        $this->assertSame(
            hash('sha256', Storage::disk('transport_documents')->get($firstVersion->storage_path)),
            $firstVersion->sha256,
        );
        $this->get(route('vendor-invoices.documents.preview', [$invoice, $firstVersion]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->get(route('vendor-invoices.documents.download', [$invoice, $firstVersion]))
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename=invoice-asli-vendor.pdf');

        $this->put(route('transactions.invoices.update', [$transaction, $invoice]), [
            'status' => 'received',
            'invoice_document' => $this->invoiceDocumentUpload('invoice-asli-vendor-revisi.pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $versions = $invoice->documentVersions()->orderBy('version')->get();
        $this->assertSame([1, 2], $versions->pluck('version')->all());
        $this->assertSame($firstVersion->storage_path, $versions[0]->storage_path);
        Storage::disk('transport_documents')->assertExists($versions[0]->storage_path);
        Storage::disk('transport_documents')->assertExists($versions[1]->storage_path);
        $this->get(route('transactions.invoices.edit', [$transaction, $invoice]))
            ->assertOk()
            ->assertSee('Versi 1')
            ->assertSee('Versi 2')
            ->assertSee('invoice-asli-vendor.pdf')
            ->assertSee('invoice-asli-vendor-revisi.pdf');
    }

    public function test_automatic_invoice_confirmation_requires_and_archives_vendor_document(): void
    {
        [$operator, , , $transaction] = $this->createFixture();
        $invoice = VendorInvoice::create([
            'vendor_id' => $transaction->vendor_id,
            'total_amount' => '100.00',
            'status' => 'under_review',
            'source' => 'automatic',
            'vendor_confirmation_status' => 'pending',
            'prepared_at' => now(),
            'recorded_by' => $operator->id,
        ]);
        $invoice->transactions()->attach($transaction->id, [
            'billed_amount' => '100.00',
            'service_cost' => '10.00',
        ]);
        $this->actingAs($operator, 'web')
            ->get(route('transactions.invoices.edit', [$transaction, $invoice]))
            ->assertOk()
            ->assertSee('name="invoice_document"', false)
            ->assertSee('vendor-confirmed-invoice-document');
        $confirmationData = [
            'invoice_number' => 'INV-VENDOR-CONFIRMED',
            'invoice_date' => today()->toDateString(),
            'confirm' => '1',
        ];

        $this->actingAs($operator, 'web')
            ->post(route('transactions.invoices.confirm-vendor', [$transaction, $invoice]), $confirmationData)
            ->assertSessionHasErrors('invoice_document');
        $this->assertSame('pending', $invoice->fresh()->vendor_confirmation_status);
        $this->assertSame(0, $invoice->documentVersions()->count());

        $this->post(route('transactions.invoices.confirm-vendor', [$transaction, $invoice]), [
            ...$confirmationData,
            'invoice_document' => $this->invoiceDocumentUpload('invoice-resmi-vendor.pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $invoice->refresh();
        $documentVersion = $invoice->documentVersions()->firstOrFail();
        $this->assertSame('confirmed', $invoice->vendor_confirmation_status);
        $this->assertSame('awaiting_payment', $invoice->status);
        $this->assertSame('INV-VENDOR-CONFIRMED', $invoice->invoice_number);
        $this->assertSame(1, $documentVersion->version);
        Storage::disk('transport_documents')->assertExists($documentVersion->storage_path);
        $this->assertDatabaseHas('audit_logs', [
            'subject_type' => $invoice->getMorphClass(),
            'subject_id' => $invoice->id,
            'event' => 'vendor_invoice.document_uploaded',
        ]);
    }

    public function test_transport_list_shows_creation_time_payment_status_and_completed_color_state(): void
    {
        Storage::fake('transport_documents');
        [$operator, , , $transaction] = $this->createFixture();

        $this->actingAs($operator, 'web')
            ->get(route('transactions.index'))
            ->assertOk()
            ->assertSee('Dibuat')
            ->assertSee('Status pembayaran')
            ->assertSee($transaction->created_at->timezone('Asia/Jakarta')->format('d M Y'))
            ->assertSee($transaction->created_at->timezone('Asia/Jakarta')->format('H:i'))
            ->assertSee('Belum dicatat invoice')
            ->assertSee('value="'.$transaction->waste_type_id.'"', false)
            ->assertSee('>'.$transaction->wasteType->name.'</option>', false)
            ->assertDontSee('&quot;name&quot;:&quot;'.$transaction->wasteType->name, false)
            ->assertSee('data-open-internal-form', false)
            ->assertSee('data-internal-form-modal', false)
            ->assertSee('class="internal-status-pill is-completed"', false);

        $this->post(route('transactions.invoices.store', $transaction), [
            'invoice_number' => 'INV-STATUS-001',
            'invoice_document' => $this->invoiceDocumentUpload(),
            'transaction_ids' => [$transaction->id],
            'vendor_rate_ids' => [$transaction->id => $this->fixtureRateId($transaction)],
        ])->assertRedirect();

        $invoice = VendorInvoice::query()->where('invoice_number', 'INV-STATUS-001')->firstOrFail();
        $this->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee(
                'href="'.route('transactions.invoices.edit', [$transaction, $invoice]).'"',
                false,
            )
            ->assertSee('>Kelola</a>', false)
            ->assertDontSee('data-modal-title="Kelola invoice', false)
            ->assertSee(
                'href="'.route('vendor-invoices.xendit-payouts.create', $invoice).'">Transfer</a>',
                false,
            );

        $this->get(route('transactions.index'))
            ->assertOk()
            ->assertSee('Invoice diterima');

        $this->post(route('vendor-invoices.payments.store', $invoice), [
            'amount' => '100.00',
            'status' => 'paid',
            'paid_at' => today()->toDateString(),
            'evidence' => UploadedFile::fake()->create('bukti.pdf', 20, 'application/pdf'),
        ])->assertRedirect();

        $this->get(route('transactions.index'))
            ->assertOk()
            ->assertSee('Lunas');

        $this->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertDontSee('>Bayar</a>', false);
    }

    public function test_transfer_page_shows_full_whole_rupiah_balance_without_an_amount_input(): void
    {
        config([
            'services.xendit.secret_key' => 'xnd_development_test-key',
            'services.xendit.webhook_token' => 'test-webhook-token',
            'services.xendit.is_production' => false,
            'services.xendit.payout_defaults.source_of_fund' => 'BUSINESS_REVENUE',
            'services.xendit.payout_defaults.purpose_code' => 'SHIPMENT',
        ]);
        [$operator, , $vendor, $transaction] = $this->createFixture();
        $vendor->update([
            'address' => 'Karawang Barat',
            'street_line_1' => 'Jalan vendor untuk pengujian',
        ]);
        $this->createVendorBankAccount($vendor, 'Nama Pemilik Uji', '1234567890');
        $invoice = VendorInvoice::create([
            'vendor_id' => $vendor->id,
            'invoice_number' => 'INV-MODAL-XENDIT',
            'invoice_date' => today()->toDateString(),
            'total_amount' => '100.00',
            'status' => 'received',
            'recorded_by' => $operator->id,
        ]);
        $invoice->transactions()->attach($transaction->id, [
            'billed_amount' => '100.00',
            'service_cost' => '10.00',
        ]);

        $this->actingAs($operator, 'web')
            ->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee(
                'href="'.route('vendor-invoices.xendit-payouts.create', $invoice).'">Transfer</a>',
                false,
            );

        $this->get(route('vendor-invoices.xendit-payouts.create', [
            'invoice' => $invoice,
        ]))
            ->assertOk()
            ->assertSee('Transfer ke vendor')
            ->assertSee('Seluruh sisa tagihan')
            ->assertSee('Rp 100')
            ->assertDontSee('name="amount"', false)
            ->assertSee('name="bank_account_id"', false)
            ->assertDontSee('name="source_of_fund"', false)
            ->assertDontSee('name="purpose_code"', false)
            ->assertSee('•••• 7890')
            ->assertSee('Transfer sebagian tidak tersedia.')
            ->assertSee('Mode uji coba aktif. Jika payout berhasil, saldo uji coba Xendit berkurang; tidak ada uang sungguhan yang berpindah.')
            ->assertDontSee('Kelola invoice dan pembayaran');

        $invoice->update(['total_amount' => '100.50']);
        $this->get(route('vendor-invoices.xendit-payouts.create', $invoice))
            ->assertOk()
            ->assertSee('Sisa tagihan bukan Rupiah bulat.')
            ->assertDontSee('name="bank_account_id"', false);

        $this->post(route('vendor-invoices.xendit-payouts.store', $invoice), [
            'bank_account_id' => $invoice->vendor->bankAccounts()->firstOrFail()->id,
            'confirm' => '1',
        ])->assertSessionHasErrors([
            'xendit' => 'Sisa tagihan harus berupa Rupiah bulat agar dapat ditransfer penuh melalui Xendit.',
        ]);
        Http::assertNothingSent();
    }

    public function test_transfer_link_and_form_keep_the_workspace_tab_auth_context(): void
    {
        config([
            'services.xendit.secret_key' => 'xnd_development_test-key',
            'services.xendit.webhook_token' => 'test-webhook-token',
            'services.xendit.is_production' => false,
            'services.xendit.payout_defaults.source_of_fund' => 'BUSINESS_REVENUE',
            'services.xendit.payout_defaults.purpose_code' => 'SHIPMENT',
        ]);
        [$operator, $supervisor, $vendor, $transaction] = $this->createFixture();
        $vendor->update([
            'address' => 'Karawang Barat',
            'street_line_1' => 'Jalan vendor untuk pengujian',
        ]);
        $this->createVendorBankAccount($vendor, 'Nama Pemilik Uji', '1234567890');
        $context = 'w00000000-0000-4000-8000-000000000099';

        $this->post(route('login.store'), [
            'email' => $operator->email,
            'password' => 'password',
            'context' => $context,
        ])->assertRedirect(route('dashboard', ['context' => $context]));

        $this->post(route('transactions.invoices.store', [
            'transaction' => $transaction,
            'context' => $context,
        ]), [
            'invoice_number' => 'INV-TAB-CONTEXT-001',
            'invoice_document' => $this->invoiceDocumentUpload(),
            'transaction_ids' => [$transaction->id],
            'vendor_rate_ids' => [$transaction->id => $this->fixtureRateId($transaction)],
        ])->assertRedirect(route('transactions.show', [
            'transaction' => $transaction,
            'context' => $context,
        ]));

        $invoice = VendorInvoice::query()->where('invoice_number', 'INV-TAB-CONTEXT-001')->firstOrFail();
        $this->get(route('transactions.show', [
            'transaction' => $transaction,
            'context' => $context,
        ]))
            ->assertOk()
            ->assertSee('href="'.route('vendor-invoices.xendit-payouts.create', [
                'invoice' => $invoice,
                'context' => $context,
            ]).'"', false);

        $this->get(route('vendor-invoices.xendit-payouts.create', [
            'invoice' => $invoice,
            'context' => $context,
        ]))
            ->assertOk()
            ->assertSee('action="'.route('vendor-invoices.xendit-payouts.store', [
                'invoice' => $invoice,
                'context' => $context,
            ]).'"', false)
            ->assertSee('•••• 7890')
            ->assertDontSee('Login ke sistem');
    }

    public function test_payout_page_explains_missing_vendor_details_when_form_is_unavailable(): void
    {
        config([
            'services.xendit.secret_key' => 'xnd_development_test-key',
            'services.xendit.webhook_token' => 'test-webhook-token',
            'services.xendit.is_production' => false,
            'services.xendit.payout_defaults.source_of_fund' => 'BUSINESS_REVENUE',
            'services.xendit.payout_defaults.purpose_code' => 'SHIPMENT',
        ]);
        Http::fake();
        [$operator, , $vendor, $transaction] = $this->createFixture();
        $vendor->update(['address' => 'Karawang Barat']);
        $bankAccount = $this->createVendorBankAccount($vendor, 'Nama Pemilik Uji', '1234567890');
        $invoice = VendorInvoice::create([
            'vendor_id' => $vendor->id,
            'invoice_number' => 'INV-MODAL-XENDIT-INCOMPLETE',
            'invoice_date' => today()->toDateString(),
            'total_amount' => '100.00',
            'status' => 'received',
            'recorded_by' => $operator->id,
        ]);
        $invoice->transactions()->attach($transaction->id, [
            'billed_amount' => '100.00',
            'service_cost' => '10.00',
        ]);

        $this->actingAs($operator, 'web')
            ->get(route('vendor-invoices.xendit-payouts.create', $invoice))
            ->assertOk()
            ->assertSee('Data vendor atau rekening belum lengkap.')
            ->assertSee('alamat jalan penerima')
            ->assertDontSee('name="source_of_fund"', false)
            ->assertDontSee('name="purpose_code"', false);

        $this->post(route('vendor-invoices.xendit-payouts.store', $invoice), [
            'bank_account_id' => $bankAccount->id,
            'confirm' => '1',
        ])->assertSessionHasErrors('xendit');

        Http::assertNothingSent();
        $this->assertSame(0, $invoice->payments()->count());
    }

    public function test_payout_requires_server_configured_categories_and_rejects_unconfigured_transfer(): void
    {
        config([
            'services.xendit.secret_key' => 'xnd_production_test-key',
            'services.xendit.webhook_token' => 'test-webhook-token',
            'services.xendit.is_production' => true,
            'services.xendit.payout_defaults.source_of_fund' => null,
            'services.xendit.payout_defaults.purpose_code' => null,
        ]);
        Http::fake();
        [$operator, , $vendor, $transaction] = $this->createFixture();
        $vendor->update(['address' => 'Karawang Barat']);
        $bankAccount = $this->createVendorBankAccount($vendor, 'Nama Pemilik Uji', '1234567890');
        $invoice = VendorInvoice::create([
            'vendor_id' => $vendor->id,
            'invoice_number' => 'INV-XENDIT-NO-DEFAULTS',
            'invoice_date' => today()->toDateString(),
            'total_amount' => '100.00',
            'status' => 'received',
            'recorded_by' => $operator->id,
        ]);
        $invoice->transactions()->attach($transaction->id, [
            'billed_amount' => '100.00',
            'service_cost' => '10.00',
        ]);

        $this->actingAs($operator, 'web')
            ->get(route('vendor-invoices.xendit-payouts.create', $invoice))
            ->assertOk()
            ->assertSee('Kategori transfer belum dikonfigurasi.')
            ->assertDontSee('name="source_of_fund"', false)
            ->assertDontSee('name="purpose_code"', false);

        $this->post(route('vendor-invoices.xendit-payouts.store', $invoice), [
            'bank_account_id' => $bankAccount->id,
            'confirm' => '1',
        ])->assertSessionHasErrors('xendit');

        Http::assertNothingSent();

        config([
            'services.xendit.payout_defaults.source_of_fund' => 'UNSUPPORTED_SOURCE',
            'services.xendit.payout_defaults.purpose_code' => 'SHIPMENT',
        ]);

        $this->post(route('vendor-invoices.xendit-payouts.store', $invoice), [
            'bank_account_id' => $bankAccount->id,
            'confirm' => '1',
        ])->assertSessionHasErrors('xendit');

        Http::assertNothingSent();

        config([
            'services.xendit.secret_key' => 'xnd_public_development_test-public-key',
            'services.xendit.webhook_token' => '',
            'services.xendit.is_production' => false,
            'services.xendit.payout_defaults.source_of_fund' => 'BUSINESS_REVENUE',
            'services.xendit.payout_defaults.purpose_code' => 'SHIPMENT',
        ]);

        $this->get(route('vendor-invoices.xendit-payouts.create', $invoice))
            ->assertOk()
            ->assertSee('XENDIT_SECRET_KEY berisi public key.')
            ->assertSee('XENDIT_WEBHOOK_TOKEN belum dikonfigurasi.')
            ->assertDontSee('xnd_public_development_test-public-key');
    }

    public function test_manual_payment_requires_evidence_and_offers_internal_downloadable_summary(): void
    {
        Storage::fake('transport_documents');
        [$operator, , , $transaction] = $this->createFixture();
        $invoice = VendorInvoice::create([
            'vendor_id' => $transaction->vendor_id,
            'invoice_number' => 'INV-BUKTI-001',
            'invoice_date' => today()->toDateString(),
            'total_amount' => '100.00',
            'status' => 'received',
            'recorded_by' => $operator->id,
        ]);
        $invoice->transactions()->attach($transaction->id, [
            'billed_amount' => '100.00',
            'service_cost' => '10.00',
        ]);

        $this->actingAs($operator, 'web')
            ->post(route('vendor-invoices.payments.store', $invoice), [
                'amount' => '25.00',
                'status' => 'paid',
                'paid_at' => today()->toDateString(),
            ])
            ->assertSessionHasErrors('evidence');

        $this->post(route('vendor-invoices.payments.store', $invoice), [
            'amount' => '25.00',
            'status' => 'paid',
            'paid_at' => today()->toDateString(),
            'evidence' => UploadedFile::fake()->create('bukti-pembayaran.pdf', 20, 'application/pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $payment = $invoice->payments()->firstOrFail();
        Storage::disk('transport_documents')->assertExists($payment->evidence_path);
        $this->assertSame(1, $payment->evidence_version);
        $this->assertSame(
            hash('sha256', Storage::disk('transport_documents')->get($payment->evidence_path)),
            $payment->evidence_sha256,
        );

        $preview = $this->get(route('vendor-invoices.payments.evidence.preview', [$invoice, $payment]))
            ->assertOk();
        $this->assertStringContainsString('inline', (string) $preview->headers->get('Content-Disposition'));

        $summary = $this->get(route('vendor-invoices.summary.download', $invoice))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'attachment; filename=rekap-tagihan-inv-bukti-001.pdf');
        $this->assertStringStartsWith('%PDF-', $summary->getContent());
    }

    public function test_processing_payment_accepts_rupiah_amount_and_ignores_payment_date(): void
    {
        Storage::fake('transport_documents');
        [$operator, , , $transaction] = $this->createFixture();
        $invoice = VendorInvoice::create([
            'vendor_id' => $transaction->vendor_id,
            'invoice_number' => 'INV-INPUT-PEMBAYARAN-001',
            'invoice_date' => today()->toDateString(),
            'total_amount' => '200000.00',
            'status' => 'received',
            'recorded_by' => $operator->id,
        ]);
        $invoice->transactions()->attach($transaction->id, [
            'billed_amount' => '200000.00',
            'service_cost' => '100000.00',
        ]);

        $this->actingAs($operator, 'web')
            ->post(route('vendor-invoices.payments.store', $invoice), [
                'amount' => '100.000',
                'status' => 'processing',
                'paid_at' => today()->toDateString(),
                'evidence' => UploadedFile::fake()->create('bukti-awal.pdf', 20, 'application/pdf'),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $payment = $invoice->payments()->firstOrFail();
        $this->assertSame('100000.00', $payment->amount);
        $this->assertSame('processing', $payment->status);
        $this->assertNull($payment->paid_at);

        $this->patch(route('vendor-invoices.payments.update', [$invoice, $payment]), [
            'status' => 'failed',
            'paid_at' => today()->toDateString(),
            'administrative_note' => 'Transfer belum berhasil.',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertNull($payment->fresh()->paid_at);

        $this->post(route('vendor-invoices.payments.store', $invoice), [
            'amount' => '100000',
            'status' => 'processing',
            'evidence' => UploadedFile::fake()->create('bukti-kedua.pdf', 20, 'application/pdf'),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $secondPayment = $invoice->payments()->latest('id')->firstOrFail();
        $this->assertSame('100000.00', $secondPayment->amount);
        $this->assertNull($secondPayment->paid_at);
    }

    public function test_manual_payment_history_can_be_edited_with_audit_and_invoice_limit(): void
    {
        Storage::fake('transport_documents');
        [$operator, , , $transaction] = $this->createFixture();
        $invoice = VendorInvoice::create([
            'vendor_id' => $transaction->vendor_id,
            'invoice_number' => 'INV-EDIT-PEMBAYARAN-001',
            'invoice_date' => today()->toDateString(),
            'total_amount' => '200000.00',
            'status' => 'received',
            'recorded_by' => $operator->id,
        ]);
        $invoice->transactions()->attach($transaction->id, [
            'billed_amount' => '200000.00',
            'service_cost' => '100000.00',
        ]);
        $payment = $invoice->payments()->create([
            'amount' => '100000.00',
            'status' => 'paid',
            'payment_reference' => 'REF-LAMA',
            'paid_at' => today()->subDay()->toDateString(),
            'recorded_by' => $operator->id,
        ]);

        $this->actingAs($operator, 'web')
            ->patch(route('vendor-invoices.payments.update', [$invoice, $payment]), [
                'amount' => '125000',
                'status' => 'paid',
                'payment_reference' => 'REF-KOREKSI',
                'paid_at' => today()->toDateString(),
                'administrative_note' => 'Nominal dikoreksi sesuai bukti transfer.',
                'evidence' => UploadedFile::fake()->create('bukti-koreksi.pdf', 20, 'application/pdf'),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame('125000.00', $payment->fresh()->amount);
        $existingEvidence = $payment->fresh()->only(['evidence_path', 'evidence_version', 'evidence_sha256']);

        $this->patch(route('vendor-invoices.payments.update', [$invoice, $payment]), [
            'amount' => '130000',
            'status' => 'paid',
            'paid_at' => today()->toDateString(),
            'payment_reference' => 'REF-TIMPA',
            'evidence' => UploadedFile::fake()->create('bukti-timpa.pdf', 20, 'application/pdf'),
        ])->assertSessionHasErrors('evidence');

        $this->assertSame($existingEvidence, $payment->fresh()->only(['evidence_path', 'evidence_version', 'evidence_sha256']));
        $this->assertSame('125000.00', $payment->fresh()->amount);

        $paymentEditLog = AuditLog::query()
            ->where('event', 'vendor_invoice.payment_status_updated')
            ->where('subject_id', $payment->id)
            ->firstOrFail();
        $this->assertSame('100000.00', $paymentEditLog->properties['before']['amount']);
        $this->assertSame('125000.00', $paymentEditLog->properties['after']['amount']);

        $this->actingAs($operator, 'web')
            ->get(route('transactions.invoices.edit', [$transaction, $invoice]))
            ->assertOk()
            ->assertSee('Riwayat perubahan')
            ->assertSee('REF-LAMA')
            ->assertSee('REF-KOREKSI')
            ->assertDontSee('vendor-invoice-payments/', false);

        $invoice->payments()->create([
            'amount' => '75000.00',
            'status' => 'paid',
            'paid_at' => today()->toDateString(),
            'recorded_by' => $operator->id,
        ]);

        $this->patch(route('vendor-invoices.payments.update', [$invoice, $payment]), [
            'amount' => '150000',
            'status' => 'paid',
            'paid_at' => today()->toDateString(),
        ])->assertSessionHasErrors('amount');

        $this->assertSame('125000.00', $payment->fresh()->amount);
    }

    public function test_invoice_history_uses_manual_payment_modals_and_keeps_xendit_read_only(): void
    {
        [$operator, , , $transaction] = $this->createFixture();
        $operator->update(['is_super_admin' => true]);
        $invoice = VendorInvoice::create([
            'vendor_id' => $transaction->vendor_id,
            'invoice_number' => 'INV-MODAL-PEMBAYARAN-001',
            'invoice_date' => today()->toDateString(),
            'total_amount' => '200000.00',
            'status' => 'received',
            'recorded_by' => $operator->id,
        ]);
        $invoice->transactions()->attach($transaction->id, [
            'billed_amount' => '200000.00',
            'service_cost' => '100000.00',
        ]);
        $manualPayment = $invoice->payments()->create([
            'amount' => '100000.00',
            'status' => 'paid',
            'paid_at' => today()->toDateString(),
            'recorded_by' => $operator->id,
        ]);
        $xenditPayment = $invoice->payments()->create([
            'amount' => '25000.00',
            'status' => 'processing',
            'payment_reference' => 'REF-XENDIT-TEST',
            'payment_provider' => 'xendit',
            'provider_reference' => 'po_test_modal',
            'recorded_by' => $operator->id,
        ]);

        $this->actingAs($operator, 'web')
            ->get(route('transactions.invoices.edit', [$transaction, $invoice]))
            ->assertOk()
            ->assertSee('Catat pembayaran')
            ->assertSee('id="manual-payment-create-dialog"', false)
            ->assertSee('aria-label="Edit pembayaran manual '.$manualPayment->id.'"', false)
            ->assertDontSee('aria-label="Edit pembayaran manual '.$xenditPayment->id.'"', false)
            ->assertDontSee('Tambah riwayat pembayaran');
    }

    public function test_combined_invoice_total_and_partial_payment_history_are_reported_once_without_allocations(): void
    {
        Storage::fake('transport_documents');
        [$operator, $supervisor, $vendor, $firstTransaction, $secondTransaction] = $this->createFixture();

        $this->actingAs($operator, 'web')
            ->post(route('transactions.invoices.store', $firstTransaction), [
                'invoice_number' => 'INV-GABUNGAN-001',
                'invoice_date' => today()->toDateString(),
                'invoice_document' => $this->invoiceDocumentUpload(),
                'due_date' => today()->addDays(10)->toDateString(),
                'transaction_ids' => [$firstTransaction->id, $secondTransaction->id],
                'vendor_rate_ids' => [
                    $firstTransaction->id => $this->fixtureRateId($firstTransaction),
                    $secondTransaction->id => $this->fixtureRateId($secondTransaction),
                ],
            ])
            ->assertRedirect(route('transactions.show', $firstTransaction));

        $invoice = VendorInvoice::query()->where('invoice_number', 'INV-GABUNGAN-001')->firstOrFail();
        $this->assertSame('200.00', $invoice->total_amount);
        $this->assertSame(2, $invoice->transactions()->count());
        $this->assertSame('0.00', number_format((float) $invoice->transactions()->sum('vendor_invoice_transactions.service_cost'), 2, '.', ''));
        $this->assertNull($invoice->transactions()->whereKey($firstTransaction->id)->firstOrFail()->pivot->billed_amount);
        $this->assertNull($invoice->transactions()->whereKey($secondTransaction->id)->firstOrFail()->pivot->billed_amount);

        $this->actingAs($supervisor, 'web')
            ->get(route('reports.invoices.index', ['vendor_id' => $vendor->id]))
            ->assertOk()
            ->assertSee('Jatuh tempo dalam 10 hari');

        $this->actingAs($operator, 'web')
            ->post(route('vendor-invoices.payments.store', $invoice), [
                'amount' => '50.00',
                'status' => 'processing',
                'payment_reference' => 'REF-PROSES-01',
                'evidence' => UploadedFile::fake()->create('bukti-proses.pdf', 20, 'application/pdf'),
            ])
            ->assertRedirect();

        $processingPayment = $invoice->payments()->firstOrFail();
        $existingEvidencePath = $processingPayment->evidence_path;
        $this->actingAs($operator, 'web')
            ->post(route('vendor-invoices.payments.store', $invoice), [
                'amount' => '252.00',
                'status' => 'paid',
                'paid_at' => today()->toDateString(),
                'evidence' => UploadedFile::fake()->create('bukti-berlebih.pdf', 20, 'application/pdf'),
            ])
            ->assertSessionHasErrors('amount');

        $this->actingAs($operator, 'web')
            ->patch(route('vendor-invoices.payments.update', [$invoice, $processingPayment]), [
                'status' => 'paid',
                'payment_reference' => 'REF-LUNAS-01',
                'paid_at' => today()->toDateString(),
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $payment = $processingPayment->fresh();
        $this->assertSame('paid', $payment->status);
        $this->assertSame($existingEvidencePath, $payment->evidence_path);
        Storage::disk('transport_documents')->assertExists($payment->evidence_path);

        $this->actingAs($operator, 'web')
            ->post(route('vendor-invoices.payments.store', $invoice), [
                'amount' => '150.00',
                'status' => 'paid',
                'paid_at' => today()->toDateString(),
                'evidence' => UploadedFile::fake()->create('bukti-lunas.pdf', 20, 'application/pdf'),
            ])
            ->assertRedirect();

        $invoice->refresh()->load('payments');
        $this->assertSame('Lunas', $invoice->display_status);
        $this->assertSame('200.00', $invoice->paid_amount);

        $this->actingAs($supervisor, 'web')
            ->get(route('reports.invoices.index', ['vendor_id' => $vendor->id]))
            ->assertOk()
            ->assertSee('INV-GABUNGAN-001')
            ->assertSee('Lunas')
            ->assertSee('Rp 200,00')
            ->assertSee('200,00')
            ->assertSee('tidak dicatat per transaksi')
            ->assertSee('Total nilai tagihan');

        $this->get(route('vendor-invoices.payments.evidence', [$invoice, $payment]))
            ->assertOk();

        $this->get(route('transactions.invoices.edit', [$firstTransaction, $invoice]))
            ->assertForbidden();

        $this->actingAs($operator, 'web')
            ->get(route('transactions.invoices.create', $firstTransaction))
            ->assertForbidden();
    }

    public function test_invoice_allocation_typo_can_be_corrected_and_total_change_is_audited(): void
    {
        [$operator, , , $firstTransaction, $secondTransaction] = $this->createFixture();

        $invoice = VendorInvoice::create([
            'vendor_id' => $firstTransaction->vendor_id,
            'invoice_number' => 'INV-KOREKSI-001',
            'invoice_date' => today()->toDateString(),
            'total_amount' => '300.00',
            'status' => 'received',
            'recorded_by' => $operator->id,
        ]);
        $invoice->transactions()->attach($firstTransaction->id, ['billed_amount' => '100.00', 'service_cost' => '10.00']);
        $invoice->transactions()->attach($secondTransaction->id, ['billed_amount' => '200.00', 'service_cost' => '20.00']);

        $this->actingAs($operator, 'web')
            ->get(route('transactions.invoices.edit', [$firstTransaction, $invoice]))
            ->assertOk()
            ->assertSee('Total invoice resmi dicatat pada invoice gabungan')
            ->assertSee('Alokasi invoice historis (Rp)');

        $this->put(route('transactions.invoices.update', [$firstTransaction, $invoice]), [
            'invoice_number' => 'INV-KOREKSI-001',
            'invoice_date' => today()->toDateString(),
            'status' => 'received',
            'administrative_note' => 'Koreksi salah ketik berdasarkan invoice vendor.',
            'allocations' => [
                $firstTransaction->id => '100.00',
                $secondTransaction->id => '20.00',
            ],
        ])->assertRedirect(route('transactions.invoices.edit', [$firstTransaction, $invoice]));

        $invoice->refresh();
        $this->assertSame('120.00', $invoice->total_amount);
        $this->assertSame(
            '20.00',
            number_format(
                (float) $invoice->transactions()->whereKey($secondTransaction->id)->firstOrFail()->pivot->billed_amount,
                2,
                '.',
                '',
            ),
        );

        $audit = AuditLog::query()
            ->where('subject_type', $invoice->getMorphClass())
            ->where('subject_id', $invoice->id)
            ->where('event', 'vendor_invoice.updated')
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('200.00', number_format((float) data_get($audit->properties, 'allocations.before.'.$secondTransaction->id), 2, '.', ''));
        $this->assertSame('20.00', number_format((float) data_get($audit->properties, 'allocations.after.'.$secondTransaction->id), 2, '.', ''));
        $this->assertSame('300.00', number_format((float) data_get($audit->properties, 'before.total_amount'), 2, '.', ''));
        $this->assertSame('120.00', number_format((float) data_get($audit->properties, 'after.total_amount'), 2, '.', ''));
    }

    public function test_new_invoice_has_no_manual_total_field_and_payment_accepts_rupiah_format(): void
    {
        Storage::fake('transport_documents');
        [$operator, , , $transaction] = $this->createFixture();

        $this->actingAs($operator, 'web')
            ->post(route('transactions.invoices.store', $transaction), [
                'invoice_number' => 'INV-FORMAT-RUPIAH',
                'invoice_document' => $this->invoiceDocumentUpload(),
                'transaction_ids' => [$transaction->id],
                'vendor_rate_ids' => [$transaction->id => $this->fixtureRateId($transaction)],
            ])
            ->assertRedirect(route('transactions.show', $transaction))
            ->assertSessionHasNoErrors();

        $invoice = VendorInvoice::query()->where('invoice_number', 'INV-FORMAT-RUPIAH')->firstOrFail();
        $this->assertSame('100.00', $invoice->total_amount);

        $this->get(route('transactions.invoices.edit', [$transaction, $invoice]))
            ->assertOk()
            ->assertDontSee('name="official_invoice_amount"', false)
            ->assertSee('Rp 100,00');

        $this->post(route('vendor-invoices.payments.store', $invoice), [
            'amount' => '100,00',
            'status' => 'paid',
            'paid_at' => today()->toDateString(),
            'evidence' => UploadedFile::fake()->create('bukti-rupiah.pdf', 20, 'application/pdf'),
        ])->assertRedirect();

        $invoice->refresh()->load('payments');
        $this->assertSame('100.00', $invoice->paid_amount);
        $this->assertSame('0.00', $invoice->outstanding_amount);
        $this->assertSame('Lunas', $invoice->display_status);
    }

    public function test_invoice_creation_rejects_browser_supplied_amount_and_per_transaction_allocations(): void
    {
        Storage::fake('transport_documents');
        [$operator, , , $transaction] = $this->createFixture();

        $this->actingAs($operator, 'web')
            ->post(route('transactions.invoices.store', $transaction), [
                'invoice_number' => 'INV-DITOLAK-ALOKASI',
                'invoice_document' => $this->invoiceDocumentUpload(),
                'transaction_ids' => [$transaction->id],
                'vendor_rate_ids' => [$transaction->id => $this->fixtureRateId($transaction)],
                'official_invoice_amount' => '150000',
                'allocations' => [$transaction->id => '1'],
                'service_costs' => [$transaction->id => '1'],
            ])->assertSessionHasErrors(['official_invoice_amount', 'allocations', 'service_costs']);

        $this->assertDatabaseMissing('vendor_invoices', ['invoice_number' => 'INV-DITOLAK-ALOKASI']);
    }

    public function test_operational_staff_can_add_multiple_encrypted_vendor_bank_accounts_from_admin_vendor_section(): void
    {
        [$operator, , $vendor, $transaction] = $this->createFixture();
        $this->actingAs($operator, 'web')
            ->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('ADMINISTRASI VENDOR')
            ->assertSee('Tambah rekening vendor')
            ->assertDontSee('Rekening vendor untuk pembayaran Xendit');

        $this->post(route('transactions.vendor-bank-accounts.store', $transaction), [
            'account_holder_name' => 'Pemilik Rekening Uji',
            'account_number' => '0099887766',
            'bank_code' => 'CENAIDJA',
            '_modal_context' => 'vendor-bank-account',
        ])
            ->assertRedirect();

        $firstAccount = $vendor->bankAccounts()->firstOrFail();
        $this->assertSame('0099887766', $firstAccount->account_number);
        $this->assertNotSame('0099887766', DB::table('vendor_bank_accounts')->where('id', $firstAccount->id)->value('account_number'));
        $this->assertSame(1, $vendor->bankAccounts()->count());

        $audit = AuditLog::query()->where('event', 'vendor_bank_account.created')->where('subject_id', $firstAccount->id)->firstOrFail();
        $this->assertStringNotContainsString('0099887766', json_encode($audit->properties));
        $this->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('data-open-dialog="vendor-bank-account-edit-dialog-'.$firstAccount->id.'"', false)
            ->assertSee('id="vendor-bank-account-edit-dialog-'.$firstAccount->id.'"', false)
            ->assertSee('Nomor rekening baru (opsional)');

        $this->put(route('transactions.vendor-bank-accounts.update', [$transaction, $firstAccount]), [
            'account_holder_name' => 'Pemilik Rekening Diperbarui',
            'account_number' => '',
            'bank_code' => 'BMRIIDJA',
            '_modal_context' => 'vendor-bank-account-edit-'.$firstAccount->id,
        ])->assertRedirect();

        $firstAccount->refresh();
        $this->assertSame('Pemilik Rekening Diperbarui', $firstAccount->account_holder_name);
        $this->assertSame('BMRIIDJA', $firstAccount->bank_code);
        $this->assertSame('0099887766', $firstAccount->account_number);

        $updateAudit = AuditLog::query()
            ->where('event', 'vendor_bank_account.updated')
            ->where('subject_id', $firstAccount->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertStringNotContainsString('0099887766', json_encode($updateAudit->properties));
        $this->assertSame('7766', $updateAudit->properties['before']['account_number_last_four']);
        $this->assertSame('7766', $updateAudit->properties['after']['account_number_last_four']);

        $this->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('data-open-dialog="vendor-bank-account-edit-dialog-'.$firstAccount->id.'"', false)
            ->assertSee('id="vendor-bank-account-edit-dialog-'.$firstAccount->id.'"', false)
            ->assertSee('Nomor rekening baru (opsional)');

        $this->put(route('transactions.vendor-bank-accounts.update', [$transaction, $firstAccount]), [
            'account_holder_name' => 'Pemilik Rekening Diperbarui',
            'account_number' => '',
            'bank_code' => 'BMRIIDJA',
            '_modal_context' => 'vendor-bank-account-edit-'.$firstAccount->id,
        ])->assertRedirect();

        $firstAccount->refresh();
        $this->assertSame('Pemilik Rekening Diperbarui', $firstAccount->account_holder_name);
        $this->assertSame('BMRIIDJA', $firstAccount->bank_code);
        $this->assertSame('0099887766', $firstAccount->account_number);

        $updateAudit = AuditLog::query()
            ->where('event', 'vendor_bank_account.updated')
            ->where('subject_id', $firstAccount->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertStringNotContainsString('0099887766', json_encode($updateAudit->properties));
        $this->assertSame('7766', $updateAudit->properties['before']['account_number_last_four']);
        $this->assertSame('7766', $updateAudit->properties['after']['account_number_last_four']);

        $this->post(route('transactions.vendor-bank-accounts.store', $transaction), [
            'account_holder_name' => 'Pemilik Rekening Kedua',
            'account_number' => '0001234567890',
            'bank_code' => 'BRINIDJA',
        ])->assertRedirect();
        $this->assertSame(2, $vendor->bankAccounts()->count());

        $this->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('Bank Mandiri')
            ->assertSee('Bank Rakyat Indonesia (BRI)')
            ->assertSee('Pemilik Rekening Diperbarui')
            ->assertSee('•••• 7766')
            ->assertSee('•••• 7890')
            ->assertDontSee('0099887766')
            ->assertDontSee('Xendit');

        $this->post(route('transactions.vendor-bank-accounts.store', $transaction), [
            'account_holder_name' => 'Pemilik Rekening Uji',
            'account_number' => '009988776655',
            'bank_code' => 'BANK-UNKNOWN',
        ])->assertSessionHasErrors('bank_code');

        $this->patch(route('transactions.vendor-bank-accounts.status', [$transaction, $firstAccount]))
            ->assertRedirect();
        $this->assertFalse($firstAccount->fresh()->is_active);
    }

    public function test_unreadable_vendor_bank_account_is_not_rendered_or_used_and_can_be_repaired_without_losing_history(): void
    {
        config([
            'services.xendit.secret_key' => 'xnd_development_test-key',
            'services.xendit.webhook_token' => 'test-webhook-token',
            'services.xendit.is_production' => false,
            'services.xendit.payout_defaults.source_of_fund' => 'BUSINESS_REVENUE',
            'services.xendit.payout_defaults.purpose_code' => 'SHIPMENT',
        ]);
        Http::fake();

        [$operator, , $vendor, $transaction] = $this->createFixture();
        $vendor->update([
            'address' => 'Karawang Barat',
            'street_line_1' => 'Jalan vendor untuk pengujian',
        ]);
        $damagedAccount = $this->createVendorBankAccount($vendor, 'Pemilik Rekening Rusak', '1234567890');
        $validAccount = $this->createVendorBankAccount($vendor, 'Pemilik Rekening Valid', '0987654321');
        DB::table('vendor_bank_accounts')
            ->where('id', $damagedAccount->id)
            ->update(['account_number' => 'invalid-bank-account-ciphertext']);
        DB::table('vendors')
            ->where('id', $vendor->id)
            ->update(['xendit_account_number' => 'invalid-vendor-account-ciphertext']);

        $invoice = VendorInvoice::create([
            'vendor_id' => $vendor->id,
            'invoice_number' => 'INV-DAMAGED-ACCOUNT',
            'invoice_date' => today()->toDateString(),
            'total_amount' => '1200.00',
            'status' => 'received',
            'source' => 'manual',
            'vendor_confirmation_status' => 'confirmed',
            'recorded_by' => $operator->id,
        ]);
        $invoice->transactions()->attach($transaction->id, [
            'service_cost' => '1200.00',
            'billed_amount' => '1200.00',
        ]);

        for ($paymentIndex = 1; $paymentIndex <= 12; $paymentIndex++) {
            $status = $paymentIndex === 1 ? 'paid' : 'failed';
            $invoice->payments()->create([
                'vendor_bank_account_id' => $damagedAccount->id,
                'amount' => '1.00',
                'status' => $status,
                'payment_reference' => 'HISTORY-'.str_pad((string) $paymentIndex, 2, '0', STR_PAD_LEFT),
                'paid_at' => $status === 'paid' ? today()->toDateString() : null,
                'payment_provider' => 'manual',
                'recorded_by' => $operator->id,
            ]);
        }

        $this->actingAs($operator, 'web')
            ->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('Tidak dapat dibaca · perlu diperbarui')
            ->assertSee('Nomor rekening baru (wajib untuk perbaikan)')
            ->assertDontSee('invalid-bank-account-ciphertext')
            ->assertDontSee('invalid-vendor-account-ciphertext');

        $this->get(route('transactions.invoices.edit', [$transaction, $invoice]))
            ->assertOk()
            ->assertSee('RIWAYAT PEMBAYARAN')
            ->assertSee('HISTORY-12')
            ->assertSee('tidak dapat dibaca · perlu diperbarui');

        $this->get(route('vendor-invoices.xendit-payouts.create', $invoice))
            ->assertOk()
            ->assertSee('<option value="'.$validAccount->id.'"', false)
            ->assertDontSee('<option value="'.$damagedAccount->id.'"', false)
            ->assertSee('Ada rekening vendor yang tidak dapat dibaca')
            ->assertSee('Perbarui rekening vendor');

        $this->post(route('vendor-invoices.xendit-payouts.store', $invoice), [
            'bank_account_id' => $damagedAccount->id,
            'confirm' => '1',
        ])->assertSessionHasErrors([
            'bank_account_id' => 'Nomor rekening vendor tidak dapat dibaca. Administrator harus memperbarui rekening sebelum transfer.',
        ]);
        Http::assertNothingSent();
        $this->assertSame(12, $invoice->payments()->count());

        $this->put(route('transactions.vendor-bank-accounts.update', [$transaction, $damagedAccount]), [
            'account_holder_name' => 'Pemilik Rekening Rusak',
            'account_number' => '',
            'bank_code' => 'CENAIDJA',
            '_modal_context' => 'vendor-bank-account-edit-'.$damagedAccount->id,
        ])->assertSessionHasErrors([
            'account_number' => 'Nomor rekening tersimpan tidak dapat dibaca. Masukkan nomor rekening baru untuk memperbaikinya.',
        ]);
        $this->assertSame(
            'invalid-bank-account-ciphertext',
            DB::table('vendor_bank_accounts')->where('id', $damagedAccount->id)->value('account_number'),
        );

        $this->put(route('transactions.vendor-bank-accounts.update', [$transaction, $damagedAccount]), [
            'account_holder_name' => 'Pemilik Rekening Diperbaiki',
            'account_number' => '0987654321',
            'bank_code' => 'CENAIDJA',
            '_modal_context' => 'vendor-bank-account-edit-'.$damagedAccount->id,
        ])->assertRedirect(route('transactions.show', $transaction));

        $repairedAccount = $damagedAccount->fresh();
        $this->assertSame('readable', $repairedAccount->accountNumberData()['status']);
        $this->assertSame('0987654321', $repairedAccount->accountNumberData()['value']);
        $this->assertNotSame(
            '0987654321',
            DB::table('vendor_bank_accounts')->where('id', $damagedAccount->id)->value('account_number'),
        );
        $this->assertArrayNotHasKey('account_number', $repairedAccount->toArray());
        $this->assertSame(12, $invoice->payments()->count());
        $this->assertSame(1, $invoice->payments()->where('status', 'paid')->count());
        $this->assertSame(
            $damagedAccount->id,
            $invoice->payments()->where('payment_reference', 'HISTORY-01')->value('vendor_bank_account_id'),
        );

        $updateAudit = AuditLog::query()
            ->where('event', 'vendor_bank_account.updated')
            ->where('subject_id', $damagedAccount->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('unreadable', $updateAudit->properties['before']['account_number_status']);
        $this->assertSame('4321', $updateAudit->properties['after']['account_number_last_four']);
        $this->assertStringNotContainsString('0987654321', json_encode($updateAudit->properties));
        $this->assertStringNotContainsString('invalid-bank-account-ciphertext', json_encode($updateAudit->properties));
    }

    public function test_supervisor_cannot_approve_payout_with_an_unreadable_vendor_bank_account(): void
    {
        config([
            'services.xendit.secret_key' => 'xnd_development_test-key',
            'services.xendit.webhook_token' => 'test-webhook-token',
            'services.xendit.is_production' => false,
        ]);
        Http::fake();

        [$operator, $supervisor, $vendor, $transaction] = $this->createFixture();
        $bankAccount = $this->createVendorBankAccount($vendor, 'Pemilik Rekening Rusak', '1234567890');
        DB::table('vendor_bank_accounts')
            ->where('id', $bankAccount->id)
            ->update(['account_number' => 'invalid-bank-account-ciphertext']);
        $invoice = VendorInvoice::create([
            'vendor_id' => $vendor->id,
            'invoice_number' => 'INV-APPROVAL-DAMAGED-ACCOUNT',
            'invoice_date' => today()->toDateString(),
            'total_amount' => '100.00',
            'status' => 'received',
            'source' => 'manual',
            'vendor_confirmation_status' => 'confirmed',
            'recorded_by' => $operator->id,
        ]);
        $invoice->transactions()->attach($transaction->id, [
            'service_cost' => '100.00',
            'billed_amount' => '100.00',
        ]);
        $payment = $invoice->payments()->create([
            'vendor_bank_account_id' => $bankAccount->id,
            'amount' => '25.00',
            'status' => 'processing',
            'payment_reference' => 'REF-DAMAGED-ACCOUNT',
            'payment_provider' => 'xendit',
            'provider_idempotency_key' => 'IDEMPOTENCY-DAMAGED-ACCOUNT',
            'provider_status' => 'AWAITING_APPROVAL',
            'provider_source_of_fund' => 'BUSINESS_REVENUE',
            'provider_purpose_code' => 'SHIPMENT',
            'approval_status' => 'awaiting_approval',
            'recorded_by' => $operator->id,
        ]);

        $this->actingAs($supervisor, 'web')
            ->post(route('vendor-invoices.payments.xendit-approve', [$invoice, $payment]))
            ->assertSessionHasErrors([
                'xendit' => 'Nomor rekening vendor tidak dapat dibaca. Administrator harus memperbarui rekening sebelum transfer disetujui.',
            ]);

        Http::assertNothingSent();
        $payment->refresh();
        $this->assertSame('processing', $payment->status);
        $this->assertSame('awaiting_approval', $payment->approval_status);
        $this->assertSame('AWAITING_APPROVAL', $payment->provider_status);
    }

    public function test_supervisor_cannot_approve_payout_with_inactive_missing_or_foreign_bank_account(): void
    {
        config([
            'services.xendit.secret_key' => 'xnd_development_test-key',
            'services.xendit.webhook_token' => 'test-webhook-token',
            'services.xendit.is_production' => false,
        ]);
        Http::fake();

        [$operator, $supervisor, $vendor] = $this->createFixture();
        $inactiveAccount = $this->createVendorBankAccount($vendor, 'Rekening Nonaktif', '1111111111');
        $inactiveAccount->update(['is_active' => false]);
        $foreignVendor = Vendor::create(['name' => 'Vendor Rekening Asing', 'is_active' => true]);
        $foreignAccount = $this->createVendorBankAccount($foreignVendor, 'Rekening Asing', '2222222222');
        $cases = [
            [
                'name' => 'INACTIVE',
                'account_id' => $inactiveAccount->id,
                'message' => 'Rekening tujuan sudah tidak aktif. Persetujuan tidak diproses.',
            ],
            [
                'name' => 'MISSING',
                'account_id' => null,
                'message' => 'Rekening tujuan tidak tersedia atau bukan milik vendor invoice. Persetujuan tidak diproses.',
            ],
            [
                'name' => 'FOREIGN',
                'account_id' => $foreignAccount->id,
                'message' => 'Rekening tujuan tidak tersedia atau bukan milik vendor invoice. Persetujuan tidak diproses.',
            ],
        ];

        foreach ($cases as $case) {
            $invoice = VendorInvoice::create([
                'vendor_id' => $vendor->id,
                'invoice_number' => 'INV-APPROVAL-'.$case['name'],
                'invoice_date' => today()->toDateString(),
                'total_amount' => '100.00',
                'status' => 'received',
                'source' => 'manual',
                'vendor_confirmation_status' => 'confirmed',
                'recorded_by' => $operator->id,
            ]);
            $payment = $invoice->payments()->create([
                'vendor_bank_account_id' => $case['account_id'],
                'amount' => '25.00',
                'status' => 'processing',
                'payment_reference' => 'REF-APPROVAL-'.$case['name'],
                'payment_provider' => 'xendit',
                'provider_idempotency_key' => 'IDEMPOTENCY-APPROVAL-'.$case['name'],
                'provider_status' => 'AWAITING_APPROVAL',
                'provider_source_of_fund' => 'BUSINESS_REVENUE',
                'provider_purpose_code' => 'SHIPMENT',
                'approval_status' => 'awaiting_approval',
                'recorded_by' => $operator->id,
            ]);

            $this->actingAs($supervisor, 'web')
                ->post(route('vendor-invoices.payments.xendit-approve', [$invoice, $payment]))
                ->assertSessionHasErrors(['xendit' => $case['message']]);

            $payment->refresh();
            $this->assertSame('processing', $payment->status);
            $this->assertSame('awaiting_approval', $payment->approval_status);
            $this->assertSame('AWAITING_APPROVAL', $payment->provider_status);
        }

        Http::assertNothingSent();
    }

    public function test_xendit_development_payout_stays_reserved_until_verified_and_can_be_reversed(): void
    {
        Storage::fake('transport_documents');
        config([
            'services.xendit.secret_key' => 'xnd_development_test-key',
            'services.xendit.webhook_token' => 'test-webhook-token',
            'services.xendit.is_production' => false,
            'services.xendit.payout_defaults.source_of_fund' => 'BUSINESS_REVENUE',
            'services.xendit.payout_defaults.purpose_code' => 'SHIPMENT',
        ]);
        $statusRefreshCount = 0;
        Http::fake(function (ClientRequest $request) use (&$statusRefreshCount) {
            if ($request->method() === 'POST') {
                return Http::response([
                    'payout_id' => 'po_test_001',
                    'status' => 'ACCEPTED',
                    'reference_id' => $request->data()['reference_id'],
                ]);
            }

            $statusRefreshCount++;

            return Http::response([
                'payout_id' => 'po_test_001',
                'status' => $statusRefreshCount === 1 ? 'REQUESTED' : 'REVERSED',
                'failure_code' => $statusRefreshCount === 1 ? null : 'INVALID_DESTINATION',
            ]);
        });

        [$operator, $supervisor, $vendor, $transaction] = $this->createFixture();
        $vendor->update([
            'address' => 'Karawang Barat',
            'street_line_1' => 'Jalan vendor untuk pengujian',
        ]);
        $this->createVendorBankAccount($vendor, 'Nama Pemilik Uji', '1234567890');
        $selectedBankAccount = $this->createVendorBankAccount($vendor, 'Pemilik Rekening Kedua', '0008877665544', 'BRINIDJA');

        $this->actingAs($operator, 'web')
            ->post(route('transactions.invoices.store', $transaction), [
                'invoice_number' => 'INV-XENDIT-001',
                'invoice_document' => $this->invoiceDocumentUpload(),
                'transaction_ids' => [$transaction->id],
                'vendor_rate_ids' => [$transaction->id => $this->fixtureRateId($transaction)],
            ])
            ->assertRedirect();

        $invoice = VendorInvoice::query()->where('invoice_number', 'INV-XENDIT-001')->firstOrFail();
        $this->post(route('vendor-invoices.xendit-payouts.store', $invoice), [
            'amount' => '1',
            'bank_account_id' => $selectedBankAccount->id,
            'confirm' => '1',
        ])->assertSessionHasErrors('amount');
        $this->assertSame(0, $invoice->payments()->count());

        $this->post(route('vendor-invoices.xendit-payouts.store', $invoice), [
            'bank_account_id' => $selectedBankAccount->id,
            'confirm' => '1',
        ])->assertRedirect(route('transactions.invoices.edit', [$transaction, $invoice]));

        $payment = $invoice->payments()->firstOrFail();
        $this->assertSame('xendit', $payment->payment_provider);
        $this->assertSame('100.00', $payment->amount);
        $this->assertSame('processing', $payment->status);
        $this->assertSame('approved', $payment->approval_status);
        $this->assertSame('ACCEPTED', $payment->provider_status);
        $this->assertNotNull($payment->provider_reference);
        $this->assertSame($selectedBankAccount->id, $payment->vendor_bank_account_id);
        $this->assertSame('BUSINESS_REVENUE', $payment->provider_source_of_fund);
        $this->assertSame('SHIPMENT', $payment->provider_purpose_code);
        $payment->refresh();
        $this->assertSame('po_test_001', $payment->provider_reference);
        $this->assertSame('0.00', $invoice->fresh()->paid_amount);
        $this->assertNotSame('0008877665544', DB::table('vendor_bank_accounts')->where('id', $selectedBankAccount->id)->value('account_number'));

        $this->actingAs($operator, 'web')
            ->get(route('transactions.invoices.edit', [$transaction, $invoice]))
            ->assertOk()
            ->assertSee('RIWAYAT PEMBAYARAN')
            ->assertSee('Diproses')
            ->assertSee('po_test_001');

        Http::assertSent(function (ClientRequest $request) use ($vendor): bool {
            $payload = $request->data();
            $recipientAddress = data_get($payload, 'recipient.address', []);

            return $request->url() === 'https://api.xendit.co/v3/payouts'
                && $request->hasHeader('Idempotency-key')
                && data_get($payload, 'payout_details.destination_amount') === 100
                && data_get($payload, 'source_of_fund') === 'BUSINESS_REVENUE'
                && data_get($payload, 'purpose_code') === 'SHIPMENT'
                && is_array($recipientAddress)
                && data_get($recipientAddress, 'city') === $vendor->address
                && data_get($recipientAddress, 'street_line_1') === $vendor->street_line_1
                && data_get($payload, 'recipient.account_details.account_number') === '0008877665544'
                && data_get($payload, 'recipient.account_details.routing_value_1') === 'BRINIDJA';
        });

        $this->post(route('vendor-invoices.xendit-payouts.store', $invoice), [
            'bank_account_id' => $selectedBankAccount->id,
            'confirm' => '1',
        ])->assertSessionHasErrors('xendit');
        Http::assertSentCount(2);

        $this->postJson(route('webhooks.xendit.payouts'), [
            'event' => 'v3_payout.succeeded',
            'data' => [
                'payout_id' => 'po_test_001',
                'reference_id' => $payment->payment_reference,
                'status' => 'SUCCEEDED',
            ],
        ], ['x-callback-token' => 'wrong-token'])->assertUnauthorized();

        $this->postJson(route('webhooks.xendit.payouts'), [
            'event' => 'v3_payout.succeeded',
            'data' => [
                'payout_id' => 'po_test_001',
                'reference_id' => $payment->payment_reference,
                'status' => 'SUCCEEDED',
            ],
        ], ['x-callback-token' => 'test-webhook-token'])->assertOk();

        $payment->refresh();
        $this->assertSame('paid', $payment->status);
        $this->assertSame('SUCCEEDED', $payment->provider_status);
        $this->assertSame('100.00', $invoice->fresh()->paid_amount);
        $this->assertNotNull($payment->evidence_path);
        $this->assertSame(64, strlen($payment->evidence_sha256));
        Storage::disk('transport_documents')->assertExists($payment->evidence_path);

        $this->actingAs($operator, 'web')
            ->get(route('vendor-invoices.payments.evidence.preview', [$invoice, $payment]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->get(route('vendor-invoices.payments.evidence', [$invoice, $payment]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'attachment; filename=bukti-transfer-xendit-'.$payment->id.'.pdf');

        $this->post(route('vendor-invoices.payments.xendit-refresh', [$invoice, $payment]))
            ->assertRedirect()
            ->assertSessionHas('status');

        $payment->refresh();
        $invoice->refresh()->load('payments');
        $this->assertSame('failed', $payment->status);
        $this->assertSame('REVERSED', $payment->provider_status);
        $this->assertSame('0.00', $invoice->paid_amount);
        Http::assertSentCount(3);
    }

    public function test_opening_invoice_refreshes_xendit_status_and_generates_downloadable_proof_on_success(): void
    {
        Storage::fake('transport_documents');
        config([
            'services.xendit.secret_key' => 'xnd_development_test-key',
            'services.xendit.webhook_token' => 'test-webhook-token',
            'services.xendit.is_production' => false,
            'services.xendit.payout_defaults.source_of_fund' => 'BUSINESS_REVENUE',
            'services.xendit.payout_defaults.purpose_code' => 'SHIPMENT',
        ]);
        Http::fake(function (ClientRequest $request) {
            if ($request->method() === 'POST') {
                return Http::response([
                    'payout_id' => 'po_test_auto_success',
                    'status' => 'ACCEPTED',
                    'reference_id' => $request->data()['reference_id'],
                ]);
            }

            return Http::response([
                'payout_id' => 'po_test_auto_success',
                'status' => 'SUCCEEDED',
            ]);
        });

        [$operator, $supervisor, $vendor, $transaction] = $this->createFixture();
        $vendor->update([
            'address' => 'Karawang Barat',
            'street_line_1' => 'Jalan vendor untuk pengujian',
        ]);
        $bankAccount = $this->createVendorBankAccount($vendor, 'Nama Pemilik Uji', '1234567890');

        $this->actingAs($operator, 'web')
            ->post(route('transactions.invoices.store', $transaction), [
                'invoice_number' => 'INV-XENDIT-AUTO-001',
                'invoice_document' => $this->invoiceDocumentUpload(),
                'transaction_ids' => [$transaction->id],
                'vendor_rate_ids' => [$transaction->id => $this->fixtureRateId($transaction)],
            ])
            ->assertRedirect();

        $invoice = VendorInvoice::query()->where('invoice_number', 'INV-XENDIT-AUTO-001')->firstOrFail();
        $this->post(route('vendor-invoices.xendit-payouts.store', $invoice), [
            'bank_account_id' => $bankAccount->id,
            'confirm' => '1',
        ])->assertRedirect(route('transactions.invoices.edit', [$transaction, $invoice]));

        $payment = $invoice->payments()->firstOrFail();
        $this->assertSame('processing', $payment->status);
        $this->actingAs($operator, 'web')
            ->get(route('transactions.invoices.edit', [$transaction, $invoice]))
            ->assertOk()
            ->assertSee('Bukti konfirmasi otomatis dari Xendit')
            ->assertSee('Lihat bukti')
            ->assertSee('Unduh');

        $payment->refresh();
        $this->assertSame('paid', $payment->status);
        $this->assertSame('SUCCEEDED', $payment->provider_status);
        $this->assertSame('100.00', $invoice->fresh()->paid_amount);
        Storage::disk('transport_documents')->assertExists($payment->evidence_path);
        $this->assertStringStartsWith('%PDF', Storage::disk('transport_documents')->get($payment->evidence_path));

        $payment->load(['invoice.vendor', 'vendorBankAccount']);
        $receiptHtml = view('petugas_operasional.invoices.xendit-payment-receipt', [
            'payment' => $payment,
            'invoice' => $payment->invoice,
            'bankAccount' => $payment->vendorBankAccount,
            'bankOptions' => app(XenditPayoutGateway::class)->indonesiaBankOptions(),
            'generatedAt' => now('Asia/Jakarta'),
        ])->render();
        $this->assertStringContainsString('Bank Central Asia (BCA)', $receiptHtml);
        $this->assertStringNotContainsString('CENAIDJA', $receiptHtml);
    }

    public function test_xendit_payout_rejection_does_not_reduce_invoice_balance(): void
    {
        config([
            'services.xendit.secret_key' => 'xnd_development_test-key',
            'services.xendit.webhook_token' => 'test-webhook-token',
            'services.xendit.is_production' => false,
            'services.xendit.payout_defaults.source_of_fund' => 'BUSINESS_REVENUE',
            'services.xendit.payout_defaults.purpose_code' => 'SHIPMENT',
        ]);
        Http::fake([
            'https://api.xendit.co/v3/payouts' => Http::response([
                'error_code' => 'REQUEST_FORBIDDEN_ERROR',
                'message' => 'API key is forbidden.',
            ], 403),
        ]);

        [$operator, $supervisor, $vendor, $transaction] = $this->createFixture();
        $vendor->update([
            'address' => 'Karawang Barat',
            'street_line_1' => 'Jalan vendor untuk pengujian',
        ]);
        $bankAccount = $this->createVendorBankAccount($vendor, 'Nama Pemilik Uji', '1234567890');

        $this->actingAs($operator, 'web')
            ->post(route('transactions.invoices.store', $transaction), [
                'invoice_number' => 'INV-XENDIT-REJECTED',
                'invoice_document' => $this->invoiceDocumentUpload(),
                'transaction_ids' => [$transaction->id],
                'vendor_rate_ids' => [$transaction->id => $this->fixtureRateId($transaction)],
            ])
            ->assertRedirect();

        $invoice = VendorInvoice::query()->where('invoice_number', 'INV-XENDIT-REJECTED')->firstOrFail();
        $this->post(route('vendor-invoices.xendit-payouts.store', $invoice), [
            'bank_account_id' => $bankAccount->id,
            'confirm' => '1',
        ])
            ->assertRedirect(route('transactions.invoices.edit', [$transaction, $invoice]))
            ->assertSessionHasErrors('xendit');

        $payment = $invoice->payments()->firstOrFail();
        $payment->refresh();
        $this->assertSame('failed', $payment->status);
        $this->assertSame('REQUEST_FORBIDDEN_ERROR', $payment->provider_failure_code);
        $this->assertSame('0.00', $invoice->fresh()->paid_amount);
        $this->assertSame('100.00', $invoice->fresh()->outstanding_amount);
    }

    public function test_xendit_validation_rejection_shows_safe_field_paths(): void
    {
        config([
            'services.xendit.secret_key' => 'xnd_development_test-key',
            'services.xendit.webhook_token' => 'test-webhook-token',
            'services.xendit.is_production' => false,
            'services.xendit.payout_defaults.source_of_fund' => 'BUSINESS_REVENUE',
            'services.xendit.payout_defaults.purpose_code' => 'SHIPMENT',
        ]);
        Http::fake([
            'https://api.xendit.co/v3/payouts' => Http::response([
                'error_code' => 'API_VALIDATION_ERROR',
                'message' => 'Inputs are failing validation.',
                'errors' => [
                    ['field' => 'recipient.address.city', 'messages' => ['Confidential test message']],
                    [
                        'source' => ['pointer' => '/recipient/account_details/account_number'],
                        'detail' => 'Invalid account number',
                    ],
                    [
                        'loc' => ['body', 'recipient', 'business_name'],
                        'msg' => 'Confidential test message',
                    ],
                    'recipient.details.registration_number: Confidential validation message',
                ],
            ], 400),
        ]);

        [$operator, $supervisor, $vendor, $transaction] = $this->createFixture();
        $vendor->update([
            'address' => 'Karawang Barat',
            'street_line_1' => 'Jalan vendor untuk pengujian',
        ]);
        $bankAccount = $this->createVendorBankAccount($vendor, 'Nama Pemilik Uji', '1234567890');

        $this->actingAs($operator, 'web')
            ->post(route('transactions.invoices.store', $transaction), [
                'invoice_number' => 'INV-XENDIT-VALIDATION',
                'invoice_document' => $this->invoiceDocumentUpload(),
                'transaction_ids' => [$transaction->id],
                'vendor_rate_ids' => [$transaction->id => $this->fixtureRateId($transaction)],
            ])
            ->assertRedirect();

        $invoice = VendorInvoice::query()->where('invoice_number', 'INV-XENDIT-VALIDATION')->firstOrFail();
        $response = $this->post(route('vendor-invoices.xendit-payouts.store', $invoice), [
            'bank_account_id' => $bankAccount->id,
            'confirm' => '1',
        ])->assertSessionHasErrors('xendit');

        $payment = $invoice->payments()->firstOrFail();
        $errorBag = session('errors');
        $this->assertNotNull($errorBag);
        $this->assertStringContainsString('recipient.address.city', $errorBag->first('xendit'));
        $this->assertStringContainsString('recipient.account_details.account_number', $errorBag->first('xendit'));
        $this->assertStringContainsString('recipient.business_name', $errorBag->first('xendit'));
        $this->assertStringContainsString('recipient.details.registration_number', $errorBag->first('xendit'));

        $payment->refresh();
        $this->assertSame('failed', $payment->status);
        $this->assertSame('API_VALIDATION_ERROR', $payment->provider_failure_code);
        $this->assertStringContainsString('recipient.address.city', $payment->administrative_note);
        $this->assertStringNotContainsString('Confidential test message', $payment->administrative_note);
        $this->assertStringNotContainsString('Confidential validation message', $payment->administrative_note);
        $this->assertSame('0.00', $invoice->fresh()->paid_amount);
        $this->assertSame('100.00', $invoice->fresh()->outstanding_amount);

        $audit = AuditLog::query()
            ->where('event', 'vendor_invoice.xendit_payout_rejected')
            ->where('subject_id', $payment->id)
            ->firstOrFail();
        $this->assertSame(
            ['error_code', 'message', 'errors'],
            $audit->properties['validation_response_shape']['response_keys'],
        );
        $this->assertStringNotContainsString('Confidential test message', json_encode($audit->properties));
    }

    public function test_xendit_validation_rejection_records_shape_when_field_paths_are_missing(): void
    {
        config([
            'services.xendit.secret_key' => 'xnd_development_test-key',
            'services.xendit.webhook_token' => 'test-webhook-token',
            'services.xendit.is_production' => false,
            'services.xendit.payout_defaults.source_of_fund' => 'BUSINESS_REVENUE',
            'services.xendit.payout_defaults.purpose_code' => 'SHIPMENT',
        ]);
        Http::fake([
            'https://api.xendit.co/v3/payouts' => Http::response([
                'error_code' => 'API_VALIDATION_ERROR',
                'message' => 'Inputs are failing validation.',
            ], 400),
        ]);

        [$operator, $supervisor, $vendor, $transaction] = $this->createFixture();
        $vendor->update([
            'address' => 'Karawang Barat',
            'street_line_1' => 'Jalan vendor untuk pengujian',
        ]);
        $bankAccount = $this->createVendorBankAccount($vendor, 'Nama Pemilik Uji', '1234567890');

        $this->actingAs($operator, 'web')
            ->post(route('transactions.invoices.store', $transaction), [
                'invoice_number' => 'INV-XENDIT-VALIDATION-SHAPE',
                'invoice_document' => $this->invoiceDocumentUpload(),
                'transaction_ids' => [$transaction->id],
                'vendor_rate_ids' => [$transaction->id => $this->fixtureRateId($transaction)],
            ])
            ->assertRedirect();

        $invoice = VendorInvoice::query()
            ->where('invoice_number', 'INV-XENDIT-VALIDATION-SHAPE')
            ->firstOrFail();
        $this->post(route('vendor-invoices.xendit-payouts.store', $invoice), [
            'bank_account_id' => $bankAccount->id,
            'confirm' => '1',
        ])
            ->assertRedirect(route('transactions.invoices.edit', [$transaction, $invoice]))
            ->assertSessionHasErrors('xendit');

        $payment = $invoice->payments()->firstOrFail();
        $payment->refresh();
        $this->assertStringContainsString('tidak menyertakan rincian field', $payment->administrative_note);

        $audit = AuditLog::query()
            ->where('event', 'vendor_invoice.xendit_payout_rejected')
            ->where('subject_id', $payment->id)
            ->firstOrFail();
        $this->assertSame(
            ['error_code', 'message'],
            $audit->properties['validation_response_shape']['response_keys'],
        );
        $this->assertSame(
            ['type' => 'null'],
            $audit->properties['validation_response_shape']['errors'],
        );
    }

    public function test_invoice_correction_cannot_reduce_total_below_processing_or_paid_payments(): void
    {
        Storage::fake('transport_documents');
        [$operator, , , $firstTransaction, $secondTransaction] = $this->createFixture();

        $invoice = VendorInvoice::create([
            'vendor_id' => $firstTransaction->vendor_id,
            'invoice_number' => 'INV-KOREKSI-BAYAR-001',
            'invoice_date' => today()->toDateString(),
            'total_amount' => '300.00',
            'status' => 'received',
            'recorded_by' => $operator->id,
        ]);
        $invoice->transactions()->attach($firstTransaction->id, ['billed_amount' => '100.00', 'service_cost' => '10.00']);
        $invoice->transactions()->attach($secondTransaction->id, ['billed_amount' => '200.00', 'service_cost' => '20.00']);

        $this->actingAs($operator, 'web');
        $this->post(route('vendor-invoices.payments.store', $invoice), [
            'amount' => '50.00',
            'status' => 'processing',
            'evidence' => UploadedFile::fake()->create('bukti-proses.pdf', 20, 'application/pdf'),
        ])->assertRedirect();

        $response = $this->put(route('transactions.invoices.update', [$firstTransaction, $invoice]), [
            'invoice_number' => 'INV-KOREKSI-BAYAR-001',
            'invoice_date' => today()->toDateString(),
            'status' => 'received',
            'administrative_note' => null,
            'allocations' => [
                $firstTransaction->id => '20.00',
                $secondTransaction->id => '20.00',
            ],
        ]);
        $this->assertTrue(
            session()->has('errors'),
            'Expected an allocation validation error; response status '.$response->status()
                .' redirected to '.(string) $response->headers->get('Location')
                .'; session keys: '.implode(', ', array_keys(session()->all())),
        );
        $response->assertSessionHasErrors('allocations');

        $this->assertSame('300.00', $invoice->fresh()->total_amount);
        $this->assertSame(
            '200.00',
            number_format(
                (float) $invoice->transactions()->whereKey($secondTransaction->id)->firstOrFail()->pivot->billed_amount,
                2,
                '.',
                '',
            ),
        );
    }

    public function test_invoice_group_rejects_transactions_from_a_different_vendor(): void
    {
        [$operator, , , $transaction] = $this->createFixture();
        $otherVendor = Vendor::create(['name' => 'Vendor Lain', 'is_active' => true]);
        $otherVehicle = Vehicle::create([
            'vendor_id' => $otherVendor->id,
            'plate_number' => 'TEST-002',
            'is_active' => true,
        ]);
        $otherTransaction = TransportTransaction::create([
            'transaction_number' => 'TRX-VENDOR-LAIN',
            'scheduled_at' => now()->addHour(),
            'vendor_id' => $otherVendor->id,
            'vehicle_id' => $otherVehicle->id,
            'waste_type_id' => $transaction->waste_type_id,
            'origin_location_id' => $transaction->origin_location_id,
            'destination_location_id' => $transaction->destination_location_id,
            'status' => TransactionStatus::Approved,
            'created_by' => $operator->id,
        ]);

        $this->actingAs($operator, 'web')
            ->post(route('transactions.invoices.store', $transaction), [
                'invoice_number' => 'INV-CROSS-VENDOR',
                'invoice_document' => $this->invoiceDocumentUpload(),
                'transaction_ids' => [$transaction->id, $otherTransaction->id],
                'vendor_rate_ids' => [
                    $transaction->id => $this->fixtureRateId($transaction),
                    $otherTransaction->id => $this->fixtureRateId($transaction),
                ],
            ])
            ->assertSessionHasErrors('transaction_ids');

        $this->assertDatabaseMissing('vendor_invoices', ['invoice_number' => 'INV-CROSS-VENDOR']);
    }

    /**
     * @return array{User, User, Vendor, TransportTransaction, TransportTransaction}
     */
    private function createVendorBankAccount(
        Vendor $vendor,
        string $accountHolderName,
        string $accountNumber,
        string $bankCode = 'CENAIDJA',
    ): VendorBankAccount {
        return $vendor->bankAccounts()->create([
            'account_holder_name' => $accountHolderName,
            'account_number' => $accountNumber,
            'bank_code' => $bankCode,
            'is_active' => true,
        ]);
    }

    private function invoiceDocumentUpload(string $name = 'invoice-vendor.pdf'): UploadedFile
    {
        return UploadedFile::fake()->create($name, 20, 'application/pdf');
    }

    private function fixtureRateId(TransportTransaction $transaction): int
    {
        return (int) VendorRate::query()
            ->where('vendor_id', $transaction->vendor_id)
            ->where('waste_type_id', $transaction->waste_type_id)
            ->where('rate', '250.00')
            ->value('id');
    }

    private function setVerifiedWeight(
        TransportTransaction $transaction,
        User $supervisor,
        string $tareWeight,
        string $grossWeight,
    ): void {
        $weighing = $transaction->currentWeighing;
        $netWeight = number_format((float) $grossWeight - (float) $tareWeight, 3, '.', '');
        $weighing->update([
            'tare_weight' => $tareWeight,
            'gross_weight' => $grossWeight,
            'net_weight' => $netWeight,
        ]);
        Approval::query()
            ->where('weighing_record_id', $weighing->id)
            ->update([
                'actual_tonnage' => $netWeight,
                'decided_by' => $supervisor->id,
            ]);
        $transaction->unsetRelation('currentWeighing');
    }

    private function replicateReadyTransaction(
        TransportTransaction $source,
        User $operator,
        User $supervisor,
        string $transactionNumber,
    ): TransportTransaction {
        $transaction = $source->replicate();
        $transaction->transaction_number = $transactionNumber;
        $transaction->scheduled_at = now()->addHours(3);
        $transaction->save();

        $document = $source->documents()->firstOrFail()->replicate();
        $document->transport_transaction_id = $transaction->id;
        $document->uploaded_by = $operator->id;
        $document->storage_path = $transaction->id.'/surat-jalan.pdf';
        $document->save();

        $sourceWeighing = $source->currentWeighing;
        $weighing = $sourceWeighing->replicate();
        $weighing->transport_transaction_id = $transaction->id;
        $weighing->ticket_reference = 'INVOICE-'.$transaction->id;
        $weighing->tare_ticket_reference = 'INVOICE-TARE-'.$transaction->id;
        $weighing->gross_ticket_reference = 'INVOICE-GROSS-'.$transaction->id;
        $weighing->evidence_path = $transaction->id.'/weighing.pdf';
        $weighing->tare_evidence_path = $transaction->id.'/tare.pdf';
        $weighing->gross_evidence_path = $transaction->id.'/gross.pdf';
        $weighing->save();

        $approval = Approval::query()
            ->where('weighing_record_id', $sourceWeighing->id)
            ->firstOrFail()
            ->replicate();
        $approval->transport_transaction_id = $transaction->id;
        $approval->weighing_record_id = $weighing->id;
        $approval->decided_by = $supervisor->id;
        $approval->save();

        return $transaction->fresh();
    }

    private function createFixture(): array
    {
        $operator = User::factory()->create(['role' => Role::Operational, 'is_active' => true]);
        $supervisor = User::factory()->create(['role' => Role::Supervisor, 'is_active' => true]);
        $vendor = Vendor::create(['name' => 'Vendor Invoice Uji', 'is_active' => true]);
        $vehicle = Vehicle::create([
            'vendor_id' => $vendor->id,
            'plate_number' => 'INV-001',
            'is_active' => true,
        ]);
        $secondVehicle = Vehicle::create([
            'vendor_id' => $vendor->id,
            'plate_number' => 'INV-002',
            'is_active' => true,
        ]);
        $wasteType = WasteType::create([
            'name' => 'Limbah Invoice Uji',
            'code' => 'INV-UJI',
            'category' => 'B3',
            'is_active' => true,
        ]);
        VendorRate::create([
            'vendor_id' => $vendor->id,
            'waste_type_id' => $wasteType->id,
            'rate' => '250.00',
            'effective_from' => today()->subDay()->toDateString(),
            'effective_to' => null,
            'is_active' => true,
        ]);
        $origin = Location::create([
            'name' => 'Asal Invoice Uji',
            'location_type' => 'asal',
            'is_active' => true,
        ]);
        $destination = Location::create([
            'name' => 'Tujuan Invoice Uji',
            'location_type' => 'tujuan',
            'is_active' => true,
        ]);

        $firstTransaction = TransportTransaction::create([
            'transaction_number' => 'TRX-INVOICE-001',
            'scheduled_at' => now()->addHour(),
            'vendor_id' => $vendor->id,
            'vehicle_id' => $vehicle->id,
            'waste_type_id' => $wasteType->id,
            'origin_location_id' => $origin->id,
            'destination_location_id' => $destination->id,
            'status' => TransactionStatus::Approved,
            'created_by' => $operator->id,
        ]);
        $secondTransaction = TransportTransaction::create([
            'transaction_number' => 'TRX-INVOICE-002',
            'scheduled_at' => now()->addHours(2),
            'vendor_id' => $vendor->id,
            'vehicle_id' => $secondVehicle->id,
            'waste_type_id' => $wasteType->id,
            'origin_location_id' => $origin->id,
            'destination_location_id' => $destination->id,
            'status' => TransactionStatus::Approved,
            'created_by' => $operator->id,
        ]);

        foreach ([$firstTransaction, $secondTransaction] as $transaction) {
            TransportDocument::create([
                'transport_transaction_id' => $transaction->id,
                'document_type' => 'Surat Jalan',
                'original_name' => 'surat-jalan.pdf',
                'storage_path' => $transaction->id.'/surat-jalan.pdf',
                'mime_type' => 'application/pdf',
                'file_size' => 100,
                'uploaded_by' => $operator->id,
                'verified_by' => $supervisor->id,
                'verified_at' => now(),
                'verification_status' => 'verified',
            ]);

            $weighing = WeighingRecord::create([
                'transport_transaction_id' => $transaction->id,
                'version' => 1,
                'weighed_vehicle_id' => $transaction->vehicle_id,
                'gross_weight' => '500.000',
                'tare_weight' => '100.000',
                'net_weight' => '400.000',
                'weighed_at' => now(),
                'tare_weighed_at' => now()->subMinute(),
                'gross_weighed_at' => now(),
                'ticket_reference' => 'INVOICE-'.$transaction->id,
                'tare_ticket_reference' => 'INVOICE-TARE-'.$transaction->id,
                'gross_ticket_reference' => 'INVOICE-GROSS-'.$transaction->id,
                'evidence_path' => $transaction->id.'/weighing.pdf',
                'tare_evidence_path' => $transaction->id.'/tare.pdf',
                'gross_evidence_path' => $transaction->id.'/gross.pdf',
                'weighed_by' => $operator->id,
                'tare_weighed_by' => $operator->id,
                'gross_weighed_by' => $operator->id,
                'tare_verified_at' => now(),
                'tare_verified_by' => $supervisor->id,
                'gross_verified_at' => now(),
                'gross_verified_by' => $supervisor->id,
                'status' => 'current',
            ]);

            Approval::create([
                'transport_transaction_id' => $transaction->id,
                'weighing_record_id' => $weighing->id,
                'decision' => 'approved',
                'actual_tonnage' => $weighing->net_weight,
                'decided_by' => $supervisor->id,
            ]);
        }

        $this->applyPermissions($supervisor, [
            'dashboard.view',
            'profile.view',
            'transactions.view',
            'invoices.reports',
            'verification.approve',
        ]);

        return [$operator, $supervisor, $vendor, $firstTransaction, $secondTransaction];
    }

    /**
     * @param  list<string>  $permissionKeys
     */
    private function applyPermissions(User $user, array $permissionKeys): void
    {
        $overrides = [];

        foreach (AccessPermission::query()->where('is_administrator_only', false)->get(['id', 'key']) as $permission) {
            $overrides[$permission->id] = [
                'is_granted' => in_array($permission->key, $permissionKeys, true),
            ];
        }

        $user->permissionOverrides()->sync($overrides);
        $user->clearPermissionCache();
    }
}
