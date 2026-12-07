<?php

namespace Tests\Feature;

use App\Enums\ApprovalDecision;
use App\Enums\Role;
use App\Enums\TransactionStatus;
use App\Enums\WeighingRecordStatus;
use App\Models\AccessPermission;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Driver;
use App\Models\Location;
use App\Models\TransportTransaction;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vendor;
use App\Models\VendorBankAccount;
use App\Models\VendorInvoice;
use App\Models\VendorInvoicePayment;
use App\Models\VendorRate;
use App\Models\Warehouse;
use App\Models\WasteType;
use App\Models\WeighingRecord;
use App\Models\WeighingResultDocument;
use App\Services\GeneratedTransportDocumentService;
use App\Services\ImlNumberRegistry;
use App\Services\OperationalTonnageSummary;
use App\Services\TransportProgressTimeline;
use App\Services\TransportQrCodeService;
use App\Services\TransportSnapshotService;
use App\Services\TransportWorkflow;
use App\Services\WeighingResultDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Mockery;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class TransportWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_iml_pdf_is_the_single_generated_qr_and_both_transport_pdfs_are_served(): void
    {
        Storage::fake('transport_documents');
        [$operator, , , $transaction] = $this->createWorkflowFixture();
        $qrToken = $transaction->qr_token;
        $anotherTransaction = app(TransportWorkflow::class)->createTransaction([
            'scheduled_at' => now()->addHours(2),
            'iml_number' => '44189762',
            'vendor_id' => $transaction->vendor_id,
            'vehicle_id' => $transaction->vehicle_id,
            'waste_type_id' => $transaction->waste_type_id,
            'origin_location_id' => $transaction->origin_location_id,
            'destination_location_id' => $transaction->destination_location_id,
            'document_tonnage' => '900.000',
            'notes' => null,
        ], $operator);

        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $qrToken);
        $this->assertNotSame($qrToken, $anotherTransaction->qr_token);
        $qrPayload = app(TransportQrCodeService::class)->payload($transaction);
        $this->assertSame('https://wastera.web.id/verifikasi/dokumen/'.$qrToken.'/iml', $qrPayload);
        $this->assertSame(
            'https://wastera.web.id/verifikasi/dokumen/'.$qrToken.'/surat-jalan',
            app(TransportQrCodeService::class)->payload($transaction, 'surat-jalan'),
        );
        $this->actingAs($operator, 'web')
            ->get(route('transactions.documents.generated', [$transaction, 'iml']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertSee('%PDF', false);

        $this->get(route('transactions.documents.generated', [$transaction, 'surat-jalan']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertSee('%PDF', false);
        Storage::disk('transport_documents')->assertExists([
            'generated/'.$transaction->id.'/iml.pdf',
            'generated/'.$transaction->id.'/surat-jalan.pdf',
        ]);

        $documentSnapshot = app(TransportSnapshotService::class)->resolve($transaction);
        $imlPdfView = view('workspace.documents.transport', [
            'transaction' => $transaction,
            'documentSnapshot' => $documentSnapshot,
            'documentType' => 'IML',
            'qrCodeDataUri' => 'data:image/svg+xml;base64,',
        ])->render();
        $this->assertStringContainsString('QR IML', $imlPdfView);
        $this->assertStringNotContainsString('Tonase', $imlPdfView);

        $waybillPdfView = view('workspace.documents.transport', [
            'transaction' => $transaction,
            'documentSnapshot' => $documentSnapshot,
            'documentType' => 'Surat Jalan',
            'qrCodeDataUri' => null,
        ])->render();
        $this->assertStringNotContainsString('QR Code transaksi pengangkutan', $waybillPdfView);
        $this->assertStringNotContainsString('Tonase', $waybillPdfView);

        $transaction->update(['scheduled_at' => now()->addDays(2)]);

        $this->assertSame($qrToken, $transaction->fresh()->qr_token);
    }

    public function test_transaction_details_do_not_render_a_separate_qr_code(): void
    {
        Storage::fake('transport_documents');
        [$operator, , , $transaction] = $this->createWorkflowFixture();
        $documents = app(GeneratedTransportDocumentService::class);
        $this->assertTrue($documents->regenerate($transaction, 'iml'));
        $this->assertTrue($documents->regenerate($transaction, 'surat-jalan'));
        $context = 'w00000000-0000-4000-8000-000000000099';

        $this->post(route('login.store'), [
            'email' => $operator->email,
            'password' => 'password',
            'context' => $context,
        ])->assertRedirect(route('dashboard', ['context' => $context]));

        $response = $this->get(route('transactions.show', [
            'transaction' => $transaction,
            'context' => $context,
        ]))
            ->assertOk();

        $response->assertDontSee('data:image/svg+xml;base64,', false)
            ->assertDontSee('QR Code IML')
            ->assertSee('Lihat IML')
            ->assertSee('Lihat Surat Jalan')
            ->assertDontSee('Cetak IML')
            ->assertDontSee('Unduh IML')
            ->assertDontSee('Cetak Surat Jalan')
            ->assertDontSee('Unduh Surat Jalan');
    }

    public function test_document_qr_opens_public_verification_without_login_or_operational_side_effects(): void
    {
        Storage::fake('transport_documents');
        [, , , $transaction] = $this->createWorkflowFixture();
        app(GeneratedTransportDocumentService::class)->regenerate($transaction, 'iml');
        $qrPayload = app(TransportQrCodeService::class)->payload($transaction);

        $this->get(route('documents.public-verification', [
            'token' => $transaction->qr_token,
            'type' => 'iml',
        ]))
            ->assertOk()
            ->assertSee('DOKUMEN VALID')
            ->assertSee($transaction->transaction_number)
            ->assertSee($transaction->iml_number)
            ->assertSee($transaction->vendor->name)
            ->assertSee('Gudang Uji')
            ->assertSee('Alamat Tujuan Uji')
            ->assertSee('Cetak IML')
            ->assertSee('href="'.route('documents.public-iml-download', [
                'token' => $transaction->qr_token,
                'inline' => 1,
            ]).'"', false)
            ->assertSee('target="_blank"', false)
            ->assertSee('rel="noopener"', false)
            ->assertSee('data-public-iml-print', false)
            ->assertDontSee('data-print-page', false)
            ->assertSee('Unduh PDF')
            ->assertDontSee('>'.$transaction->qr_token.'<', false);

        $this->get(route('documents.public-iml-download', ['token' => $transaction->qr_token]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'attachment; filename="iml-'.$transaction->iml_number.'.pdf"')
            ->assertSee('%PDF', false);

        $this->get(route('documents.public-iml-download', [
            'token' => $transaction->qr_token,
            'inline' => 1,
        ]))
            ->assertOk()
            ->assertHeader('content-disposition', 'inline; filename="iml-'.$transaction->iml_number.'.pdf"')
            ->assertSee('%PDF', false);

        $this->assertStringStartsWith('https://wastera.web.id/verifikasi/dokumen/', $qrPayload);
        $this->assertSame(TransactionStatus::Scheduled, $transaction->fresh()->status);
        $this->assertNull($transaction->fresh()->arrived_at);
        $this->assertSame(0, AuditLog::where('event', 'transport.qr_arrival_scanned')->count());

        $this->get(route('documents.public-iml-download', ['token' => str_repeat('a', 64)]))
            ->assertNotFound()
            ->assertSee('Dokumen IML tidak ditemukan atau tidak memenuhi syarat verifikasi publik.', false);

        $transaction->update(['status' => TransactionStatus::Cancelled]);
        $this->get(route('documents.public-iml-download', ['token' => $transaction->qr_token]))
            ->assertNotFound();

        $transaction->update(['status' => TransactionStatus::Scheduled]);
        Storage::disk('transport_documents')->delete('generated/'.$transaction->id.'/iml.pdf');
        $this->get(route('documents.public-iml-download', ['token' => $transaction->qr_token]))
            ->assertNotFound();

        $transaction->update([
            'iml_number' => null,
            'iml_recorded_at' => null,
        ]);
        $this->get(route('documents.public-iml-download', ['token' => $transaction->qr_token]))
            ->assertNotFound();
    }

    public function test_public_iml_download_shows_a_clear_error_when_pdf_generation_fails(): void
    {
        [, , , $transaction] = $this->createWorkflowFixture();
        $generatedDocuments = Mockery::mock(GeneratedTransportDocumentService::class);
        $generatedDocuments->shouldReceive('exists')->once()->andReturn(true);
        $generatedDocuments->shouldReceive('contents')
            ->once()
            ->andThrow(new HttpException(503));
        $this->app->instance(GeneratedTransportDocumentService::class, $generatedDocuments);

        $this->get(route('documents.public-iml-download', ['token' => $transaction->qr_token]))
            ->assertStatus(503)
            ->assertHeader('content-type', 'text/plain; charset=UTF-8')
            ->assertSee('PDF IML belum dapat dibuat atau dibaca', false);
    }

    public function test_public_iml_qr_redirects_to_tare_only_for_authorized_authenticated_weigher_context(): void
    {
        Storage::fake('transport_documents');
        [, $weigher, , $transaction] = $this->createWorkflowFixture();
        $transaction->update(['status' => TransactionStatus::AwaitingWeighing]);
        app(GeneratedTransportDocumentService::class)->regenerate($transaction, 'iml');
        $context = 'w00000000-0000-4000-8000-000000000098';

        $this->post(route('login.store'), [
            'email' => $weigher->email,
            'password' => 'password',
            'context' => $context,
        ])->assertRedirect(route('dashboard', ['context' => $context]));

        $this->get(route('documents.public-verification', [
            'token' => $transaction->qr_token,
            'type' => 'iml',
            'context' => $context,
        ]))->assertRedirect(route('weighing.create', [
            'transaction' => $transaction,
            'context' => $context,
        ]));
    }

    public function test_only_the_iml_pdf_embeds_the_public_verification_qr(): void
    {
        [, , , $transaction] = $this->createWorkflowFixture();
        $qrCodeService = Mockery::mock(TransportQrCodeService::class)->makePartial();

        $qrCodeService->shouldReceive('dataUri')
            ->once()
            ->with($transaction)
            ->andReturn(app(TransportQrCodeService::class)->dataUri($transaction));

        $imlPdf = $qrCodeService->documentPdf($transaction, 'iml');
        $waybillPdf = $qrCodeService->documentPdf($transaction, 'surat-jalan');

        $this->assertStringStartsWith('%PDF', $imlPdf);
        $this->assertStringStartsWith('%PDF', $waybillPdf);
        $this->assertSame(
            'https://wastera.web.id/verifikasi/dokumen/'.$transaction->qr_token.'/iml',
            app(TransportQrCodeService::class)->payload($transaction),
        );
        $this->assertSame(
            'https://wastera.web.id/verifikasi/dokumen/'.$transaction->qr_token.'/surat-jalan',
            app(TransportQrCodeService::class)->payload($transaction, 'surat-jalan'),
        );
    }

    public function test_generated_iml_qr_decodes_with_the_installed_scanner_library(): void
    {
        [, , , $transaction] = $this->createWorkflowFixture();
        $qrCodeService = app(TransportQrCodeService::class);
        $temporaryDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'wastera-qr-decode-'.bin2hex(random_bytes(6));
        File::makeDirectory($temporaryDirectory, 0755, true);

        try {
            $dataUri = $qrCodeService->dataUri($transaction);
            $svg = base64_decode(substr($dataUri, strlen('data:image/svg+xml;base64,')), true);
            $this->assertIsString($svg);
            $svgPath = $temporaryDirectory.DIRECTORY_SEPARATOR.'iml.svg';
            file_put_contents($svgPath, $svg);

            $process = new Process([
                'node',
                base_path('tests/Support/decode-transport-qr.cjs'),
                base_path('node_modules/html5-qrcode/third_party/zxing-js.umd.js'),
                $svgPath,
            ], base_path());
            $process->setTimeout(120);
            $process->run();

            $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
            $this->assertSame(
                [$qrCodeService->payload($transaction)],
                json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR),
            );
        } finally {
            File::deleteDirectory($temporaryDirectory);
        }
    }

    public function test_unknown_and_cancelled_public_document_qr_codes_do_not_expose_transaction_data(): void
    {
        Storage::fake('transport_documents');
        [, , , $transaction] = $this->createWorkflowFixture();

        $this->get(route('documents.public-verification', [
            'token' => str_repeat('0', 64),
            'type' => 'iml',
        ]))
            ->assertOk()
            ->assertSee('QR tidak dikenal atau transaksi tidak ditemukan.')
            ->assertDontSee($transaction->transaction_number);

        $transaction->update(['status' => TransactionStatus::Cancelled]);

        $this->get(route('documents.public-verification', [
            'token' => $transaction->qr_token,
            'type' => 'iml',
        ]))
            ->assertOk()
            ->assertSee('Dokumen tidak berlaku')
            ->assertDontSee($transaction->transaction_number);
    }

    public function test_saving_a_schedule_generates_both_pdfs_and_marks_their_timeline_stages_complete(): void
    {
        Storage::fake('transport_documents');
        [$operator, , , $existingTransaction] = $this->createWorkflowFixture();

        $this->actingAs($operator, 'web')
            ->post(route('transactions.store'), [
                'iml_number' => '44189762',
                'scheduled_at' => now('Asia/Jakarta')->addDays(2)->format('Y-m-d\TH:i'),
                'vendor_id' => $existingTransaction->vendor_id,
                'vehicle_id' => $existingTransaction->vehicle_id,
                'driver_id' => $existingTransaction->driver_id,
                'waste_type_id' => $existingTransaction->waste_type_id,
                'origin_location_id' => $existingTransaction->origin_location_id,
                'destination_location_id' => $existingTransaction->destination_location_id,
                'destination_company_id' => $existingTransaction->destination->company_id,
                'warehouse_id' => $existingTransaction->warehouse_id,
            ])
            ->assertRedirect();

        $created = TransportTransaction::query()->where('iml_number', '44189762')->firstOrFail();
        Storage::disk('transport_documents')->assertExists([
            'generated/'.$created->id.'/iml.pdf',
            'generated/'.$created->id.'/surat-jalan.pdf',
        ]);
        $generatedDocuments = app(GeneratedTransportDocumentService::class);
        $this->assertTrue($generatedDocuments->exists($created, 'iml'));
        $this->assertTrue($generatedDocuments->exists($created, 'surat-jalan'));
        $detail = $this->actingAs($operator, 'web')
            ->get(route('transactions.show', $created))
            ->assertOk()
            ->assertSee('PDF IML tersedia dan dapat dibuka.')
            ->assertSee('PDF Surat Jalan sistem tersedia dan dibuat')
            ->assertSee('Buka PDF IML')
            ->assertSee('Buka PDF Surat Jalan')
            ->assertDontSee('Unggah Surat Jalan')
            ->assertDontSee('Langkah 1: unggah Surat Jalan');
        $timeline = app(TransportProgressTimeline::class)->for($created->fresh());
        $this->assertSame('completed', $timeline[2]['status']);
        $this->assertSame('Buka PDF Surat Jalan', $timeline[2]['action_label']);
        $this->assertSame(
            route('transactions.documents.generated', [$created, 'surat-jalan'], false),
            $timeline[2]['action_url'],
        );
        $this->assertSame('completed', $timeline[1]['status']);
        $this->assertSame('Buka PDF IML', $timeline[1]['action_label']);
        $this->assertSame(TransactionStatus::Scheduled, $created->fresh()->status);
        $this->assertNull($created->fresh()->arrived_at);

        foreach (['iml', 'surat-jalan'] as $type) {
            $this->get(route('documents.public-verification', [
                'token' => $created->qr_token,
                'type' => $type,
            ]))
                ->assertOk()
                ->assertSee('DOKUMEN VALID')
                ->assertSee($created->transaction_number)
                ->assertSee('Lokasi Asal')
                ->assertSee('Alamat Lengkap')
                ->assertSee('Lokasi Tujuan')
                ->assertDontSee('Perusahaan asal')
                ->assertDontSee('Perusahaan tujuan');
        }
    }

    public function test_schedule_snapshots_master_data_for_documents_and_keeps_it_unchanged_after_master_edits(): void
    {
        Storage::fake('transport_documents');
        [$operator, , , $transaction] = $this->createWorkflowFixture();
        $transaction = $transaction->fresh([
            'vehicle',
            'driver',
            'wasteType',
            'origin.company',
            'destination.company',
            'warehouse.company',
        ]);
        $snapshot = $transaction->document_snapshot;
        $documents = app(GeneratedTransportDocumentService::class);

        $this->assertSame($transaction->driver_id, $transaction->driver->id);
        $this->assertSame($transaction->warehouse_id, $transaction->warehouse->id);
        $this->assertSame(1, $transaction->origin->company->locations()->count());
        $this->assertSame('Sopir Uji', $snapshot['driver']['name']);
        $this->assertSame('08123456789', $snapshot['driver']['phone']);
        $this->assertNull($snapshot['origin']['name']);
        $this->assertNull($snapshot['destination']['name']);
        $this->assertSame('PT Indah Kiat Karawang', $snapshot['origin']['company_name']);
        $this->assertSame('PT Penerima Uji', $snapshot['destination']['company_name']);
        $this->assertSame('Gudang Uji', $snapshot['warehouse']['name']);
        $this->assertSame('Alamat Asal Uji', $snapshot['origin']['address']);
        $this->assertTrue($documents->regenerate($transaction, 'iml'));
        $originalPdf = $documents->contents($transaction, 'iml');

        $transaction->vehicle->update(['plate_number' => 'B 1234 XYZ']);
        $transaction->driver->update(['name' => 'Sopir Baru', 'phone' => '08999999999']);
        $transaction->wasteType->update(['name' => 'Barang Baru']);
        $transaction->origin->company->update(['name' => 'PT Baru']);
        $transaction->warehouse->update(['name' => 'Gudang Baru', 'address' => 'Alamat Baru']);

        $this->assertSame($snapshot, $transaction->fresh()->document_snapshot);
        $this->assertSame($originalPdf, $documents->contents($transaction->fresh(), 'iml'));
        $this->get(route('documents.public-iml-download', ['token' => $transaction->qr_token]))
            ->assertOk()
            ->assertContent($originalPdf);

        $renderedDocument = view('workspace.documents.transport', [
            'transaction' => $transaction,
            'documentSnapshot' => $snapshot,
            'documentType' => 'IML',
            'qrCodeDataUri' => null,
        ])->render();
        $this->assertStringContainsString('Sopir Uji', $renderedDocument);
        $this->assertStringContainsString('08123456789', $renderedDocument);
        $this->assertStringContainsString('TEST-001', $renderedDocument);
        $this->assertStringContainsString('Gudang Uji', $renderedDocument);
        $this->assertStringContainsString('Alamat Tujuan Uji', $renderedDocument);
        $this->assertStringNotContainsString('Perusahaan asal', $renderedDocument);
        $this->assertStringNotContainsString('Perusahaan tujuan', $renderedDocument);
        $this->assertStringNotContainsString('Tempat asal', $renderedDocument);
        $this->assertStringNotContainsString('Lokasi Asal Uji', $renderedDocument);
        $this->assertStringNotContainsString('Lokasi Tujuan Uji', $renderedDocument);
        $this->assertStringNotContainsString('Sopir Baru', $renderedDocument);

        $this->actingAs($operator, 'web')
            ->get(route('transactions.show', $transaction->fresh()))
            ->assertOk()
            ->assertSee('Lokasi Asal')
            ->assertSee('Alamat Lengkap')
            ->assertSee('Lokasi Tujuan')
            ->assertDontSee('Perusahaan asal')
            ->assertDontSee('Perusahaan tujuan')
            ->assertDontSee('Alamat/tempat asal');
    }

    public function test_legacy_generated_transport_pdfs_refresh_their_presentation_without_changing_snapshots(): void
    {
        Storage::fake('transport_documents');
        [, , , $transaction] = $this->createWorkflowFixture();
        $documents = app(GeneratedTransportDocumentService::class);
        $disk = Storage::disk('transport_documents');
        $metadataPath = 'generated/'.$transaction->id.'/iml.metadata.json';

        $this->assertTrue($documents->regenerate($transaction, 'iml'));
        $metadata = json_decode($disk->get($metadataPath), true, flags: JSON_THROW_ON_ERROR);
        $snapshot = $transaction->document_snapshot;
        unset($metadata['presentation_version']);
        $disk->put($metadataPath, json_encode($metadata, JSON_THROW_ON_ERROR));

        $transaction->origin->company->update(['name' => 'PT Perusahaan Terbaru']);
        $documents->contents($transaction->fresh(), 'iml');

        $refreshedMetadata = json_decode($disk->get($metadataPath), true, flags: JSON_THROW_ON_ERROR);
        $resolvedSnapshot = app(TransportSnapshotService::class)->resolve($transaction->fresh());

        $this->assertSame(1, $refreshedMetadata['presentation_version']);
        $this->assertSame($snapshot, $transaction->fresh()->document_snapshot);
        $this->assertSame('PT Indah Kiat Karawang', $resolvedSnapshot['origin']['company_name']);
    }

    public function test_web_schedule_supports_direct_loading_from_wwt_and_power_plant_without_a_warehouse(): void
    {
        Storage::fake('transport_documents');
        [$operator, , , $fixtureTransaction] = $this->createWorkflowFixture();
        $owner = $fixtureTransaction->origin->company;
        $owner->update(['name' => 'PT Pindo Deli']);
        $fixtureTransaction->origin->update(['name' => 'WWT', 'warehouse_id' => null]);
        $receiver = $fixtureTransaction->destination->company;
        $powerPlant = Location::create([
            'company_id' => $owner->id,
            'name' => 'Power Plant',
            'location_type' => 'asal',
            'address' => 'Alamat Power Plant',
            'is_active' => true,
        ]);
        $basePayload = [
            'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'vendor_id' => $fixtureTransaction->vendor_id,
            'vehicle_id' => $fixtureTransaction->vehicle_id,
            'driver_id' => $fixtureTransaction->driver_id,
            'waste_type_id' => $fixtureTransaction->waste_type_id,
            'destination_location_id' => $fixtureTransaction->destination_location_id,
            'destination_company_id' => $receiver->id,
            'warehouse_id' => null,
        ];

        $createForm = $this->actingAs($operator, 'web')
            ->get(route('transactions.create'))
            ->assertOk()
            ->assertSee('PT Pindo Deli — WWT')
            ->assertSee('PT Pindo Deli — Power Plant')
            ->assertSee('name="origin_location_id"', false)
            ->assertDontSee('name="destination_company_id"', false)
            ->assertDontSee('name="warehouse_id"', false);
        $this->assertStringNotContainsString('Alamat Power Plant', $createForm->getContent());

        foreach ([
            ['iml_number' => '55000103', 'origin_location_id' => $fixtureTransaction->origin_location_id],
            ['iml_number' => '55000104', 'origin_location_id' => $powerPlant->id],
        ] as $route) {
            $this->actingAs($operator, 'web')
                ->post(route('transactions.store'), [...$basePayload, ...$route])
                ->assertRedirect();

            $transaction = TransportTransaction::query()->where('iml_number', $route['iml_number'])->sole();
            $this->assertNull($transaction->warehouse_id);
            $this->assertNull($transaction->document_snapshot['warehouse']);
            Storage::disk('transport_documents')->assertExists([
                'generated/'.$transaction->id.'/iml.pdf',
                'generated/'.$transaction->id.'/surat-jalan.pdf',
            ]);
        }
    }

    public function test_edit_keeps_legacy_location_ids_valid_after_master_data_changes(): void
    {
        [$operator, , , $transaction] = $this->createWorkflowFixture();
        $transaction->origin->update(['name' => 'Nama Asal Berubah']);
        $transaction->origin->company->update(['name' => 'Perusahaan Asal Berubah']);
        $this->actingAs($operator, 'web')
            ->get(route('transactions.edit', $transaction))
            ->assertOk()
            ->assertSee('value="'.$transaction->origin_location_id.'"', false)
            ->assertDontSee('name="destination_company_id"', false)
            ->assertDontSee('name="warehouse_id"', false);

        $this->put(route('transactions.update', $transaction), [
            'iml_number' => $transaction->iml_number,
            'scheduled_at' => $transaction->scheduled_at->timezone('Asia/Jakarta')->format('Y-m-d\TH:i:s'),
            'vendor_id' => $transaction->vendor_id,
            'vehicle_id' => $transaction->vehicle_id,
            'driver_id' => $transaction->driver_id,
            'waste_type_id' => $transaction->waste_type_id,
            'origin_location_id' => $transaction->origin_location_id,
            'destination_location_id' => $transaction->destination_location_id,
            'destination_company_id' => $transaction->destination->company_id,
            'warehouse_id' => $transaction->warehouse_id,
        ])->assertRedirect(route('transactions.show', $transaction));

        $this->assertSame($transaction->origin_location_id, $transaction->fresh()->origin_location_id);
        $this->assertSame($transaction->destination_location_id, $transaction->fresh()->destination_location_id);
        $this->assertNull($transaction->fresh()->document_snapshot['origin']['name']);
        $this->assertSame('PT Indah Kiat Karawang', $transaction->fresh()->document_snapshot['origin']['company_name']);
    }

    public function test_iml_timeline_requires_an_official_eight_digit_number_and_a_generated_pdf(): void
    {
        Storage::fake('transport_documents');
        [, , , $transaction] = $this->createWorkflowFixture();
        $documents = app(GeneratedTransportDocumentService::class);
        $timeline = app(TransportProgressTimeline::class);

        $transaction->update(['iml_number' => 'INVALID1']);
        $this->assertTrue($documents->regenerate($transaction->fresh(), 'iml'));
        $imlStage = $timeline->for($transaction->fresh())[1];

        $this->assertSame('issue', $imlStage['status']);
        $this->assertNull($imlStage['action_url']);
        $this->assertContains('Nomor IML tidak valid; harus tepat 8 digit angka.', $imlStage['details']);

        $transaction->update(['iml_number' => null, 'iml_recorded_at' => null]);
        $this->assertTrue($documents->regenerate($transaction->fresh(), 'iml'));
        $imlStage = $timeline->for($transaction->fresh())[1];

        $this->assertSame('waiting', $imlStage['status']);
        $this->assertNull($imlStage['action_url']);
        $this->assertContains('PDF IML belum dapat diverifikasi karena nomor resmi belum diterbitkan.', $imlStage['details']);
    }

    public function test_missing_generated_documents_are_not_marked_complete_and_can_be_regenerated(): void
    {
        Storage::fake('transport_documents');
        [$operator, , , $transaction] = $this->createWorkflowFixture();

        $this->actingAs($operator, 'web')
            ->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('PDF IML belum tersedia;')
            ->assertSee('PDF Surat Jalan gagal dibuat atau belum tersedia.')
            ->assertSee('is-issue', false);

        $this->actingAs($operator, 'web')
            ->post(route('transactions.documents.generated.regenerate', [$transaction, 'surat-jalan']))
            ->assertRedirect();

        Storage::disk('transport_documents')
            ->assertExists('generated/'.$transaction->id.'/surat-jalan.pdf');

        $this->assertSame(TransactionStatus::Scheduled, $transaction->fresh()->status);
    }

    public function test_outdated_generated_pdf_is_not_valid_when_regeneration_fails(): void
    {
        Storage::fake('transport_documents');
        [, , , $transaction] = $this->createWorkflowFixture();
        $documents = app(GeneratedTransportDocumentService::class);
        $qrToken = $transaction->qr_token;

        $this->assertTrue($documents->regenerate($transaction, 'surat-jalan'));
        $transaction->update(['scheduled_at' => now()->addDays(3)]);

        $qrCodeService = Mockery::mock(TransportQrCodeService::class);
        $qrCodeService->shouldReceive('documentPdf')
            ->once()
            ->andThrow(new RuntimeException('PDF regeneration failed.'));
        $documents = new GeneratedTransportDocumentService($qrCodeService);

        $this->assertFalse($documents->regenerate($transaction->fresh(), 'surat-jalan'));
        Storage::disk('transport_documents')->assertExists(
            'generated/'.$transaction->id.'/surat-jalan.pdf',
        );
        $this->assertFalse($documents->exists($transaction->fresh(), 'surat-jalan'));

        $this->get(route('documents.public-verification', [
            'token' => $qrToken,
            'type' => 'surat-jalan',
        ]))
            ->assertOk()
            ->assertSee('Dokumen PDF belum tersedia sehingga belum dapat diverifikasi.')
            ->assertDontSee($transaction->transaction_number);

        $timeline = app(TransportProgressTimeline::class)->for($transaction->fresh());
        $this->assertSame('issue', $timeline[2]['status']);

        $documents = new GeneratedTransportDocumentService(new TransportQrCodeService);
        $this->assertTrue($documents->regenerate($transaction->fresh(), 'surat-jalan'));
        $this->assertSame($qrToken, $transaction->fresh()->qr_token);
        $this->get(route('documents.public-verification', [
            'token' => $qrToken,
            'type' => 'surat-jalan',
        ]))
            ->assertOk()
            ->assertSee('DOKUMEN VALID')
            ->assertSee($transaction->transaction_number);
    }

    public function test_empty_iml_field_does_not_render_a_stale_duplicate_message(): void
    {
        [$operator] = $this->createWorkflowFixture();
        $errors = new ViewErrorBag;
        $errors->put('default', new MessageBag([
            'iml_number' => 'Nomor IML sudah digunakan.',
        ]));

        $response = $this->withSession([
            'errors' => $errors,
            '_old_input' => ['iml_number' => ''],
        ])
            ->actingAs($operator, 'web')
            ->get(route('transactions.create'))
            ->assertOk()
            ->assertDontSee('Nomor IML sudah digunakan.');

        $this->assertMatchesRegularExpression(
            '/id="iml-number"[\s\S]*?value=""/',
            $response->getContent(),
        );
    }

    public function test_iml_number_requires_eight_ascii_digits_and_is_unique_and_never_reused(): void
    {
        [$operator, , , $transaction] = $this->createWorkflowFixture();
        $payload = [
            'iml_number' => '',
            'scheduled_at' => now('Asia/Jakarta')->addDays(2)->format('Y-m-d\TH:i'),
            'vendor_id' => $transaction->vendor_id,
            'vehicle_id' => $transaction->vehicle_id,
            'driver_id' => $transaction->driver_id,
            'waste_type_id' => $transaction->waste_type_id,
            'origin_location_id' => $transaction->origin_location_id,
            'destination_location_id' => $transaction->destination_location_id,
            'destination_company_id' => $transaction->destination->company_id,
            'warehouse_id' => $transaction->warehouse_id,
        ];

        foreach ([
            '' => 'Nomor IML wajib diisi.',
            '4418976' => 'Nomor IML harus tepat 8 digit.',
            '441897610' => 'Nomor IML harus tepat 8 digit.',
            '44189ABC' => 'Nomor IML hanya boleh berisi angka 0-9.',
            '４４１８９７６１' => 'Nomor IML hanya boleh berisi angka 0-9.',
        ] as $number => $message) {
            $this->actingAs($operator, 'web')
                ->post(route('transactions.store'), [...$payload, 'iml_number' => (string) $number])
                ->assertSessionHasErrors(['iml_number' => $message]);
        }

        $this->actingAs($operator, 'web')
            ->post(route('transactions.store'), [...$payload, 'iml_number' => $transaction->iml_number])
            ->assertSessionHasErrors(['iml_number' => 'Nomor IML sudah digunakan.']);

        $this->actingAs($operator, 'web')
            ->get(route('transactions.create'))
            ->assertOk()
            ->assertSee('Saran nomor berikutnya yang belum digunakan:')
            ->assertSee('<strong data-iml-suggestion>44189762</strong>', false);

        $this->get(route('transactions.iml-availability', ['number' => $transaction->iml_number]))
            ->assertOk()
            ->assertJsonPath('available', false)
            ->assertJsonPath('message', 'Nomor IML sudah digunakan.');
        $this->get(route('transactions.iml-availability', ['number' => '44189762']))
            ->assertOk()
            ->assertJsonPath('available', true);

        $created = app(TransportWorkflow::class)->createTransaction([
            ...$payload,
            'iml_number' => '44189762',
        ], $operator);
        $this->assertDatabaseHas('iml_number_reservations', [
            'iml_number' => '44189762',
            'first_transaction_id' => $created->id,
        ]);

        try {
            app(TransportWorkflow::class)->createTransaction([
                ...$payload,
                'iml_number' => '44189762',
            ], $operator);
            $this->fail('A reserved IML number must not be assigned to another transaction.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Nomor IML sudah digunakan.',
                $exception->errors()['iml_number'][0],
            );
        }

        $created->update(['status' => TransactionStatus::Cancelled]);
        $created->delete();

        $this->assertTrue(app(ImlNumberRegistry::class)->isReserved('44189762'));
        $this->assertSame('44189763', app(ImlNumberRegistry::class)->nextSuggestion());
    }

    public function test_transport_index_keeps_vendor_filter_values_separate_from_form_options(): void
    {
        [$operator, , , $transaction] = $this->createWorkflowFixture();
        DB::table('vendors')
            ->where('id', $transaction->vendor_id)
            ->update(['xendit_account_number' => 'invalid-encrypted-value']);

        $this->actingAs($operator, 'web')
            ->get(route('transactions.index'))
            ->assertOk()
            ->assertSee('value="'.$transaction->vendor_id.'"', false)
            ->assertSee('>Vendor Uji</option>', false)
            ->assertSee('value="'.$transaction->waste_type_id.'"', false)
            ->assertSee('>'.$transaction->wasteType->name.'</option>', false)
            ->assertDontSee('&quot;name&quot;:&quot;'.$transaction->wasteType->name, false);

        $this->get(route('transactions.create'))
            ->assertOk()
            ->assertSee('Vendor Uji')
            ->assertSee('name="vendor_id"', false);

        $this->get(route('transactions.edit', $transaction))
            ->assertOk()
            ->assertSee('Vendor Uji')
            ->assertSee('value="'.$transaction->vendor_id.'" data-active="1" data-search-text="Vendor Uji" selected', false)
            ->assertSee('name="vendor_id"', false);
    }

    public function test_iml_suggestion_and_duplicate_checks_include_legacy_schedule_numbers(): void
    {
        [$operator, , , $transaction] = $this->createWorkflowFixture();
        $legacyNumber = '44189769';

        TransportTransaction::create([
            'transaction_number' => 'TRX-LEGACY-IML',
            'scheduled_at' => now(),
            'vendor_id' => $transaction->vendor_id,
            'vehicle_id' => $transaction->vehicle_id,
            'driver_id' => $transaction->driver_id,
            'waste_type_id' => $transaction->waste_type_id,
            'origin_location_id' => $transaction->origin_location_id,
            'destination_location_id' => $transaction->destination_location_id,
            'destination_company_id' => $transaction->destination->company_id,
            'warehouse_id' => $transaction->warehouse_id,
            'iml_number' => $legacyNumber,
            'status' => TransactionStatus::Cancelled,
            'created_by' => $operator->id,
        ]);

        $registry = app(ImlNumberRegistry::class);
        $this->assertTrue($registry->isReserved($legacyNumber));
        $this->assertSame('44189770', $registry->nextSuggestion());

        $this->actingAs($operator, 'web')
            ->get(route('transactions.iml-suggestion'))
            ->assertOk()
            ->assertJsonPath('suggestion', '44189770');

        $this->get(route('transactions.iml-availability', ['number' => $legacyNumber]))
            ->assertOk()
            ->assertJsonPath('available', false)
            ->assertJsonPath('message', 'Nomor IML sudah digunakan.');

        $this->actingAs($operator, 'web')
            ->postJson(route('transactions.store'), [
                'iml_number' => $legacyNumber,
                'scheduled_at' => now('Asia/Jakarta')->addDays(2)->format('Y-m-d\TH:i'),
                'vendor_id' => $transaction->vendor_id,
                'vehicle_id' => $transaction->vehicle_id,
                'waste_type_id' => $transaction->waste_type_id,
                'origin_location_id' => $transaction->origin_location_id,
                'destination_location_id' => $transaction->destination_location_id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['iml_number']);

        try {
            app(TransportWorkflow::class)->createTransaction([
                'iml_number' => $legacyNumber,
                'scheduled_at' => now()->addDays(2),
                'vendor_id' => $transaction->vendor_id,
                'vehicle_id' => $transaction->vehicle_id,
                'waste_type_id' => $transaction->waste_type_id,
                'origin_location_id' => $transaction->origin_location_id,
                'destination_location_id' => $transaction->destination_location_id,
            ], $operator);

            $this->fail('A legacy schedule IML number must not be assigned again.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Nomor IML sudah digunakan.',
                $exception->errors()['iml_number'][0],
            );
        }
    }

    public function test_transport_form_searches_master_data_choices_and_scopes_vehicle_options_to_vendor(): void
    {
        [$operator, , , $transaction] = $this->createWorkflowFixture();

        $this->actingAs($operator, 'web')
            ->get(route('transactions.create'))
            ->assertOk()
            ->assertSee('data-searchable-select-input="vendor"', false)
            ->assertSee('placeholder="Cari vendor terdaftar"', false)
            ->assertSee('data-searchable-select-input="vehicle"', false)
            ->assertSee('placeholder="Cari kendaraan terdaftar"', false)
            ->assertSee('data-searchable-select-input="driver"', false)
            ->assertSee('placeholder="Cari sopir terdaftar"', false)
            ->assertSee('data-searchable-select-input="waste-type"', false)
            ->assertSee('placeholder="Cari barang terdaftar"', false)
            ->assertSee('data-searchable-select-options="vendor"', false)
            ->assertSee('data-searchable-select-options="vehicle"', false)
            ->assertSee('data-searchable-select-options="driver"', false)
            ->assertSee('data-searchable-select-options="waste-type"', false)
            ->assertSee('data-active="1" data-search-text="Vendor Uji"', false)
            ->assertSee('data-search-text="Kendaraan TEST-001"', false)
            ->assertSee('data-search-text="Sopir Uji"', false)
            ->assertSee('data-search-text="Jenis Uji B3"', false)
            ->assertSee('<option value="" disabled selected>Pilih vendor pengangkutan</option>', false)
            ->assertSee('<option value="" disabled selected>Pilih kendaraan</option>', false)
            ->assertSee('<option value="" disabled selected>Pilih sopir</option>', false)
            ->assertSee('<option value="" disabled selected>Pilih barang</option>', false)
            ->assertSee('data-vendor="'.$transaction->vendor_id.'"', false)
            ->assertSee('id="vendor-id" name="vendor_id" data-searchable-select-value="vendor"', false)
            ->assertSee('id="vehicle-id" name="vehicle_id" data-searchable-select-value="vehicle"', false)
            ->assertSee('id="driver-id" name="driver_id" data-searchable-select-value="driver"', false)
            ->assertSee('id="waste-type-id" name="waste_type_id" data-searchable-select-value="waste-type"', false)
            ->assertSee('name="vendor_id"', false)
            ->assertSee('id="vendor-id-search" type="search" placeholder="Cari vendor terdaftar"', false)
            ->assertSee('id="vehicle-id-search" type="search" placeholder="Cari kendaraan terdaftar"', false)
            ->assertSee('id="driver-id-search" type="search" placeholder="Cari sopir terdaftar"', false)
            ->assertSee('id="waste-type-id-search" type="search" placeholder="Cari barang terdaftar"', false)
            ->assertDontSee('name="vendor-id-search"', false)
            ->assertDontSee('name="vehicle-id-search"', false)
            ->assertDontSee('name="driver-id-search"', false)
            ->assertDontSee('name="waste-type-id-search"', false);
    }

    public function test_schedule_forms_hide_document_tonnage_and_edit_preserves_existing_value(): void
    {
        [$operator, , , $transaction] = $this->createWorkflowFixture();

        $this->actingAs($operator, 'web')
            ->get(route('transactions.create'))
            ->assertOk()
            ->assertDontSee('name="document_tonnage"', false);

        $this->actingAs($operator, 'web')
            ->get(route('transactions.edit', $transaction))
            ->assertOk()
            ->assertDontSee('name="document_tonnage"', false);

        $this->actingAs($operator, 'web')
            ->put(route('transactions.update', $transaction), [
                'iml_number' => $transaction->iml_number,
                'scheduled_at' => $transaction->scheduled_at->timezone('Asia/Jakarta')->format('Y-m-d\TH:i:s'),
                'vendor_id' => $transaction->vendor_id,
                'vehicle_id' => $transaction->vehicle_id,
                'driver_id' => $transaction->driver_id,
                'waste_type_id' => $transaction->waste_type_id,
                'origin_location_id' => $transaction->origin_location_id,
                'destination_location_id' => $transaction->destination_location_id,
                'destination_company_id' => $transaction->destination->company_id,
                'warehouse_id' => $transaction->warehouse_id,
                'notes' => '',
            ])
            ->assertRedirect(route('transactions.show', $transaction));

        $this->assertSame('900.000', $transaction->fresh()->document_tonnage);
    }

    public function test_same_iml_qr_resolves_tara_then_gross_and_manual_iml_remains_available(): void
    {
        [$operator, $weigher, $supervisor, $transaction] = $this->createWorkflowFixture();
        $transaction->update(['status' => TransactionStatus::AwaitingWeighing]);
        $qrPayload = app(TransportQrCodeService::class)->payload($transaction);

        $this->actingAs($weigher, 'web')
            ->get(route('weighing.create', $transaction))
            ->assertOk()
            ->assertSee('Dokumen Timbang 1 atau Timbang 2 dibuat otomatis')
            ->assertDontSee('belum terhubung langsung ke alat timbang');

        $this->actingAs($weigher, 'web')
            ->get(route('qr-scan.index'))
            ->assertOk()
            ->assertSee('Nyalakan kamera')
            ->assertSee('Masukkan nomor IML')
            ->assertSee('id="qr-reader"', false);

        $this->actingAs($weigher, 'web')
            ->postJson(route('qr-scan.resolve'), [
                'code' => $qrPayload,
            ])
            ->assertOk()
            ->assertJsonPath('data.transaction_number', $transaction->transaction_number)
            ->assertJsonPath('data.iml_number', $transaction->iml_number)
            ->assertJsonPath('data.status', TransactionStatus::AwaitingWeighing->label())
            ->assertJsonPath('data.weighing_url', route('weighing.create', $transaction, false));

        $workflow = app(TransportWorkflow::class);
        $workflow->recordTare($transaction, [
            'tare_weight' => '100.000',
            'tare_weighed_at' => now('Asia/Jakarta')->subMinutes(10),
            'tare_ticket_reference' => 'TICKET-SAME-IML-TARA',
            'evidence_path' => $transaction->id.'/same-iml-tare.pdf',
        ], $weigher);
        $workflow->verifyTare($transaction->fresh(), $transaction->currentWeighing()->firstOrFail(), $weigher);
        $workflow->markLoadingComplete($transaction->fresh(), $operator);

        $this->postJson(route('qr-scan.resolve'), [
            'code' => $qrPayload,
        ])
            ->assertOk()
            ->assertJsonPath('data.transaction_number', $transaction->transaction_number)
            ->assertJsonPath('data.status', TransactionStatus::AwaitingGrossWeighing->label())
            ->assertJsonPath('data.weighing_url', route('weighing.create', $transaction, false));

        $this->postJson(route('qr-scan.resolve'), [
            'code' => $transaction->iml_number,
        ])
            ->assertOk()
            ->assertJsonPath('data.transaction_number', $transaction->transaction_number);

        $this->assertSame(3, AuditLog::where('subject_type', $transaction->getMorphClass())
            ->where('subject_id', $transaction->id)
            ->where('event', 'transport.qr_scanned')
            ->count());
    }

    public function test_unknown_and_cancelled_transport_qr_codes_are_rejected(): void
    {
        [$operator, $weigher, , $transaction] = $this->createWorkflowFixture();

        $this->actingAs($operator, 'web')
            ->postJson(route('qr-scan.resolve'), [
                'code' => 'WASTERA:1:'.str_repeat('0', 64),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');

        $transaction->update(['status' => TransactionStatus::Cancelled]);

        $this->postJson(route('qr-scan.resolve'), [
            'code' => 'WASTERA:1:'.$transaction->qr_token,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');
        $this->assertSame(2, AuditLog::where('event', 'transport.qr_scan_rejected')->count());

        $transaction->update(['status' => TransactionStatus::Completed]);

        $this->actingAs($weigher, 'web')
            ->postJson(route('qr-scan.resolve'), [
                'code' => 'WASTERA:1:'.$transaction->qr_token,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');

        $this->get(route('weighing.create', $transaction))->assertForbidden();
    }

    public function test_internal_qr_scan_follows_tare_loading_and_gross_stages_in_order(): void
    {
        Storage::fake('transport_documents');
        [$operator, $weigher, , $transaction] = $this->createWorkflowFixture();
        $workflow = app(TransportWorkflow::class);
        $this->markInTransitWithWaybill($workflow, $transaction, $operator);
        $workflow->sendToWeighing($transaction->fresh(), $operator);

        $this->actingAs($weigher, 'web')
            ->postJson(route('qr-scan.resolve'), ['code' => 'WASTERA:1:'.$transaction->qr_token])
            ->assertOk()
            ->assertJsonPath('data.status', TransactionStatus::AwaitingWeighing->label())
            ->assertJsonPath('data.stage_message', 'Tahap berikutnya adalah penimbangan Tara. Petugas mencatat berat; waktu dicatat otomatis oleh server dan Dokumen Timbang 1 dibuat terpisah.')
            ->assertJsonPath('data.weighing_url', route('weighing.create', $transaction, false));

        $workflow->recordTare($transaction->fresh(), [
            'tare_weight' => '8000.000',
            'tare_weighed_at' => now()->subMinutes(2),
            'tare_ticket_reference' => 'TICKET-QR-TARA',
            'evidence_path' => $transaction->id.'/qr-tare-proof.pdf',
        ], $weigher);

        $this->postJson(route('qr-scan.resolve'), ['code' => 'WASTERA:1:'.$transaction->qr_token])
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.code.0',
                'Tara telah dicatat dan menunggu verifikasi Petugas Timbang.',
            );

        $workflow->verifyTare($transaction->fresh(), $transaction->currentWeighing()->firstOrFail(), $weigher);
        $workflow->markLoadingComplete($transaction->fresh(), $operator);

        $this->postJson(route('qr-scan.resolve'), ['code' => 'WASTERA:1:'.$transaction->qr_token])
            ->assertOk()
            ->assertJsonPath('data.status', TransactionStatus::AwaitingGrossWeighing->label())
            ->assertJsonPath('data.weighing_url', route('weighing.create', $transaction, false));

        $scan = AuditLog::query()
            ->where('subject_type', $transaction->getMorphClass())
            ->where('subject_id', $transaction->id)
            ->where('event', 'transport.qr_scanned')
            ->where('user_id', $weigher->id)
            ->latest('id')
            ->firstOrFail();
        $this->assertNotNull(data_get($scan->properties, 'scanned_at'));
    }

    public function test_internal_qr_scan_rejects_gross_stage_without_a_recorded_tare(): void
    {
        [, $weigher, , $transaction] = $this->createWorkflowFixture();
        $transaction->update(['status' => TransactionStatus::AwaitingGrossWeighing]);

        $this->actingAs($weigher, 'web')
            ->postJson(route('qr-scan.resolve'), ['code' => 'WASTERA:1:'.$transaction->qr_token])
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.code.0',
                'Penimbangan Bruto belum dapat dilakukan sebelum hasil Tara diverifikasi Petugas Timbang.',
            );
    }

    public function test_arrival_scan_records_actor_and_allows_schedule_date_mismatch(): void
    {
        [$operator, $weigher, , $transaction] = $this->createWorkflowFixture();
        $transaction->update(['scheduled_at' => now('Asia/Jakarta')->subDays(2)]);
        $this->assertNotSame(
            now('Asia/Jakarta')->toDateString(),
            $transaction->fresh()->scheduled_at->timezone('Asia/Jakarta')->toDateString(),
        );
        $this->markInTransitWithWaybill(app(TransportWorkflow::class), $transaction, $operator);

        $this->actingAs($weigher, 'web')
            ->postJson(route('qr-scan.arrival'), [
                'code' => 'WASTERA:1:'.$transaction->qr_token,
            ])
            ->assertForbidden();

        $this->actingAs($operator, 'web')
            ->postJson(route('qr-scan.arrival'), [
                'code' => 'WASTERA:1:'.$transaction->qr_token,
            ])
            ->assertOk()
            ->assertJsonPath('data.schedule_date_mismatch', true)
            ->assertJsonPath('data.status', TransactionStatus::AwaitingWeighing->label());

        $this->assertSame(TransactionStatus::AwaitingWeighing, $transaction->fresh()->status);
        $this->assertSame($operator->id, $transaction->fresh()->arrived_by);
        $this->assertDatabaseHas('audit_logs', [
            'subject_type' => $transaction->getMorphClass(),
            'subject_id' => $transaction->id,
            'event' => 'transport.qr_arrival_scanned',
            'user_id' => $operator->id,
        ]);

        $this->postJson(route('qr-scan.arrival'), [
            'code' => 'WASTERA:1:'.$transaction->qr_token,
        ])->assertUnprocessable();
    }

    public function test_operational_staff_can_edit_from_the_transport_list_while_supervisor_is_read_only(): void
    {
        [$operator, , $supervisor, $transaction] = $this->createWorkflowFixture();

        $this->actingAs($operator, 'web')
            ->get(route('transactions.index'))
            ->assertOk()
            ->assertSee('href="'.route('transactions.edit', $transaction).'"', false)
            ->assertSee('href="'.route('transactions.show', $transaction).'"', false);

        $transaction->update(['status' => TransactionStatus::AwaitingGrossWeighing]);

        $this->actingAs($operator, 'web')
            ->get(route('transactions.index'))
            ->assertOk()
            ->assertDontSee('href="'.route('transactions.edit', $transaction).'"', false)
            ->assertSee('Edit hanya tersedia untuk status Terjadwal atau Memerlukan revisi.', false)
            ->assertSee('href="'.route('transactions.show', $transaction).'"', false);

        $this->actingAs($supervisor, 'web')
            ->get(route('transactions.index'))
            ->assertOk()
            ->assertDontSee('href="'.route('transactions.edit', $transaction).'"', false)
            ->assertSee('href="'.route('transactions.show', $transaction).'"', false);
    }

    public function test_generated_surat_jalan_is_required_before_departure_and_no_upload_step_is_offered(): void
    {
        Storage::fake('transport_documents');
        [$operator, , , $transaction] = $this->createWorkflowFixture();

        $this->actingAs($operator, 'web')
            ->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('Tandai dalam perjalanan', false)
            ->assertSee('disabled', false)
            ->assertSee('PDF Surat Jalan sistem belum tersedia.')
            ->assertDontSee('Unggah Surat Jalan')
            ->assertDontSee('Langkah 1: unggah Surat Jalan');

        $this->patch(route('transactions.in-transit', $transaction))
            ->assertSessionHasErrors('document');

        $this->assertSame(TransactionStatus::Scheduled, $transaction->fresh()->status);

        $this->get(route('transactions.documents.create', $transaction))
            ->assertOk()
            ->assertSee('PDF Surat Jalan diterbitkan otomatis oleh sistem dan tidak perlu diunggah.')
            ->assertDontSee('Untuk memenuhi syarat status Selesai');

        $this->post(route('transactions.documents.generated.regenerate', [$transaction, 'surat-jalan']))
            ->assertRedirect();

        $this->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('Tandai dalam perjalanan', false);

        $this->patch(route('transactions.in-transit', $transaction))
            ->assertRedirect();
        $this->assertSame(TransactionStatus::InTransit, $transaction->fresh()->status);
        $this->assertSame(0, $transaction->documents()->count());
    }

    public function test_qr_scan_opens_the_correct_tare_and_gross_forms_after_regranting_permission(): void
    {
        [$operator, $weigher, , $transaction] = $this->createWorkflowFixture();
        $transaction->update(['status' => TransactionStatus::AwaitingWeighing]);
        $permissionId = AccessPermission::query()
            ->where('key', 'weighing.record')
            ->value('id');

        $this->assertNotNull($permissionId);

        DB::table('role_has_permissions')
            ->where('role_key', Role::Weighing->value)
            ->where('permission_id', $permissionId)
            ->delete();

        $this->assertFalse($weigher->fresh()->hasPermission('weighing.record'));

        $migration = require database_path('migrations/2026_12_07_150000_restore_weighing_record_for_weighing_role.php');
        $migration->up();
        $weigher = $weigher->fresh();

        $this->assertTrue($weigher->hasPermission('weighing.record'));

        $this->actingAs($weigher, 'web')
            ->postJson(route('qr-scan.resolve'), ['code' => 'WASTERA:1:'.$transaction->qr_token])
            ->assertOk()
            ->assertJsonPath('data.status', TransactionStatus::AwaitingWeighing->label())
            ->assertJsonPath('data.weighing_url', route('weighing.create', $transaction, false));

        $this->get(route('weighing.create', $transaction))
            ->assertOk();

        $workflow = app(TransportWorkflow::class);
        $workflow->recordTare($transaction, [
            'tare_weight' => '100.000',
            'tare_weighed_at' => now('Asia/Jakarta')->subMinutes(10),
            'tare_ticket_reference' => 'TICKET-QR-REGRANT-TARA',
            'evidence_path' => $transaction->id.'/qr-regrant-tare.pdf',
        ], $weigher);
        $workflow->verifyTare($transaction->fresh(), $transaction->currentWeighing()->firstOrFail(), $weigher);
        $workflow->markLoadingComplete($transaction->fresh(), $operator);

        $this->postJson(route('qr-scan.resolve'), ['code' => 'WASTERA:1:'.$transaction->qr_token])
            ->assertOk()
            ->assertJsonPath('data.status', TransactionStatus::AwaitingGrossWeighing->label())
            ->assertJsonPath('data.weighing_url', route('weighing.create', $transaction, false));

        $this->get(route('weighing.create', $transaction))
            ->assertOk();
    }

    public function test_scan_resolution_is_restricted_to_the_stage_granted_by_the_users_permission(): void
    {
        [, $weigher, , $transaction] = $this->createWorkflowFixture();
        $transactionsViewPermissionId = AccessPermission::query()
            ->where('key', 'transactions.view')
            ->value('id');

        $this->assertNotNull($transactionsViewPermissionId);

        $weigher->permissionOverrides()->sync([
            $transactionsViewPermissionId => ['is_granted' => false],
        ]);
        $weigher->clearPermissionCache();

        $transaction->update(['status' => TransactionStatus::InTransit]);

        $this->actingAs($weigher, 'web')
            ->postJson(route('qr-scan.resolve'), [
                'code' => 'WASTERA:1:'.$transaction->qr_token,
            ])
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.code.0',
                'QR ini tidak berada pada tahap timbang Tara atau Bruto yang dapat diakses.',
            );

        $transaction->update(['status' => TransactionStatus::AwaitingWeighing]);

        $this->postJson(route('qr-scan.resolve'), [
            'code' => 'WASTERA:1:'.$transaction->qr_token,
        ])
            ->assertOk()
            ->assertJsonPath('data.status', TransactionStatus::AwaitingWeighing->label());

        $transaction->update(['status' => TransactionStatus::Scheduled]);

        $this->postJson(route('qr-scan.resolve'), [
            'code' => 'WASTERA:1:'.$transaction->qr_token,
        ])
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.code.0',
                'QR ini tidak berada pada tahap timbang Tara atau Bruto yang dapat diakses.',
            );

        $this->assertSame(1, AuditLog::where('event', 'transport.qr_scanned')->count());
        $this->assertSame(2, AuditLog::where('event', 'transport.qr_scan_rejected')->count());
    }

    public function test_approval_decisions_require_the_matching_action_permission(): void
    {
        [, , $supervisor, $transaction] = $this->createWorkflowFixture();
        $overrides = [];

        foreach (AccessPermission::where('is_administrator_only', false)->get(['id', 'key']) as $permission) {
            $overrides[$permission->id] = [
                'is_granted' => $permission->key === 'verification.reject',
            ];
        }

        $supervisor->permissionOverrides()->sync($overrides);
        $supervisor->clearPermissionCache();

        $this->actingAs($supervisor, 'web')
            ->post(route('supervisor.approvals.decide', $transaction), [
                'decision' => 'approved',
            ])
            ->assertForbidden();

        $this->assertSame(TransactionStatus::Scheduled, $transaction->fresh()->status);
        $this->assertSame(0, $transaction->approvals()->count());
    }

    public function test_operational_staff_cannot_decide_approval_even_with_an_explicit_permission_override(): void
    {
        Storage::fake('transport_documents');
        [$operator, $weigher, $supervisor, $transaction] = $this->createWorkflowFixture();
        $workflow = app(TransportWorkflow::class);
        $this->markInTransitWithWaybill($workflow, $transaction, $operator);
        $workflow->sendToWeighing($transaction, $operator);
        $this->recordWeighingPair($workflow, $transaction, $weigher, [
            'tare_weight' => '100.000',
            'gross_weight' => '500.000',
            'ticket_prefix' => 'TICKET-ROLE-BOUNDARY',
        ]);

        $permission = AccessPermission::where('key', 'verification.approve')->firstOrFail();
        $operator->permissionOverrides()->sync([
            $permission->id => ['is_granted' => true],
        ]);
        $operator->clearPermissionCache();

        try {
            $workflow->decideApproval(
                $transaction->fresh(),
                ApprovalDecision::Approved,
                null,
                $operator,
            );
            $this->fail('Operational staff must not decide approval through the workflow service.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $this->actingAs($operator, 'web')
            ->post(route('supervisor.approvals.decide', $transaction))
            ->assertForbidden();

        $this->assertSame(TransactionStatus::AwaitingApproval, $transaction->fresh()->status);
        $this->assertSame(0, $transaction->approvals()->count());
    }

    public function test_tare_and_gross_are_recorded_in_separate_steps_for_the_same_transaction(): void
    {
        Storage::fake('transport_documents');
        [$operator, $weigher, $supervisor, $transaction] = $this->createWorkflowFixture();
        $transaction->update(['warehouse_id' => null]);
        $transaction->unsetRelations();
        $transaction->update([
            'document_snapshot' => app(TransportSnapshotService::class)->capture($transaction),
        ]);
        $this->assertNull($transaction->document_snapshot['warehouse']);
        $workflow = app(TransportWorkflow::class);

        $this->markInTransitWithWaybill($workflow, $transaction, $operator);
        $workflow->sendToWeighing($transaction, $operator);
        $tareRecord = $workflow->recordTare($transaction, [
            'tare_weight' => '8000.000',
            'tare_ticket_reference' => 'TICKET-1001-TARA',
            'evidence_path' => '1/tare-proof.pdf',
        ], $weigher);

        $this->assertSame(TransactionStatus::AwaitingTareVerification, $transaction->fresh()->status);
        $this->assertSame('8000.000', $tareRecord->tare_weight);
        $this->assertNull($tareRecord->gross_weight);
        $this->assertNull($tareRecord->net_weight);
        $this->assertNotNull($tareRecord->tare_weighed_at);
        $this->assertNull($tareRecord->gross_weighed_at);
        $this->assertNull($tareRecord->tare_ticket_reference);
        $tareAt = $tareRecord->tare_weighed_at;
        $tareDocument = app(WeighingResultDocumentService::class)->persistSnapshot(
            $transaction->fresh(),
            $tareRecord->fresh(),
            'tare',
        );
        $this->assertStringStartsWith(
            '%PDF',
            Storage::disk('transport_documents')->get($tareDocument['path']),
        );
        $this->assertSame(1, $transaction->weighingRecords()->count());
        $workflow->verifyTare($transaction->fresh(), $tareRecord, $weigher);
        $this->assertSame(TransactionStatus::AwaitingLoading, $transaction->fresh()->status);
        $workflow->markLoadingComplete($transaction->fresh(), $operator);
        $this->assertSame(TransactionStatus::AwaitingGrossWeighing, $transaction->fresh()->status);

        $grossWeigher = User::factory()->create(['role' => Role::Weighing, 'is_active' => true]);
        $record = $workflow->recordGross($transaction->fresh(), [
            'gross_weight' => '18000.000',
            'gross_ticket_reference' => 'TICKET-1001-BRUTO',
            'evidence_path' => '1/gross-proof.pdf',
        ], $grossWeigher);

        $this->assertSame($tareRecord->id, $record->id);
        $this->assertSame('10000.000', $record->net_weight);
        $this->assertSame($tareAt->format('Y-m-d H:i:s'), $record->tare_weighed_at->format('Y-m-d H:i:s'));
        $this->assertNotNull($record->gross_weighed_at);
        $this->assertGreaterThanOrEqual($tareAt->timestamp, $record->gross_weighed_at->timestamp);
        $this->assertSame('1/tare-proof.pdf', $record->tare_evidence_path);
        $this->assertSame('1/gross-proof.pdf', $record->gross_evidence_path);
        $this->assertSame($transaction->vehicle_id, $record->weighed_vehicle_id);
        $this->assertSame($weigher->id, $record->tare_weighed_by);
        $this->assertSame($grossWeigher->id, $record->gross_weighed_by);
        $this->assertSame($grossWeigher->id, $record->weighed_by);
        $this->assertSame(TransactionStatus::AwaitingGrossVerification, $transaction->fresh()->status);
        $workflow->verifyGross($transaction->fresh(), $record, $grossWeigher);
        $this->assertSame(TransactionStatus::AwaitingApproval, $transaction->fresh()->status);
        $this->assertSame(1, $transaction->weighingRecords()->count());
        $this->assertSame(2, AuditLog::whereIn('event', ['weighing.tare_recorded', 'weighing.gross_recorded'])
            ->whereIn('user_id', [$weigher->id, $grossWeigher->id])
            ->count());

        $approval = $workflow->decideApproval(
            $transaction->fresh(),
            ApprovalDecision::Approved,
            null,
            $supervisor,
        );

        $this->assertSame('10000.000', $approval->actual_tonnage);
        $this->assertSame('900.000', $approval->document_tonnage);
        $this->assertSame('9100.000', $approval->tonnage_difference);
        $this->assertSame(TransactionStatus::Approved, $transaction->fresh()->status);
    }

    public function test_a_tare_greater_than_gross_is_rejected_without_recording_a_weight(): void
    {
        Storage::fake('transport_documents');
        [$operator, $weigher, , $transaction] = $this->createWorkflowFixture();
        $workflow = app(TransportWorkflow::class);
        $this->markInTransitWithWaybill($workflow, $transaction, $operator);
        $workflow->sendToWeighing($transaction, $operator);
        $workflow->recordTare($transaction, [
            'tare_weight' => '101.000',
            'tare_weighed_at' => now()->subMinutes(2),
            'tare_ticket_reference' => null,
            'evidence_path' => '1/tare-proof.pdf',
        ], $weigher);
        $workflow->verifyTare($transaction->fresh(), $transaction->currentWeighing()->firstOrFail(), $weigher);
        $workflow->markLoadingComplete($transaction->fresh(), $operator);

        try {
            $workflow->recordGross($transaction, [
                'gross_weight' => '100.000',
                'gross_weighed_at' => now()->subMinute(),
                'gross_ticket_reference' => null,
                'evidence_path' => '1/gross-proof.pdf',
            ], $weigher);

            $this->fail('An invalid tare/gross pair should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('gross_weight', $exception->errors());
        }

        $this->assertSame(1, $transaction->weighingRecords()->count());
        $this->assertNull($transaction->currentWeighing()->first()->gross_weight);
        $this->assertSame(TransactionStatus::AwaitingGrossWeighing, $transaction->fresh()->status);
    }

    public function test_arrival_is_recorded_and_vendor_report_uses_actual_delay_and_recorded_costs(): void
    {
        [$operator, , $supervisor, $transaction] = $this->createWorkflowFixture();
        $scheduledAt = now()->subHours(3)->startOfMinute();
        $transaction->update(['scheduled_at' => $scheduledAt]);

        $workflow = app(TransportWorkflow::class);
        $this->markInTransitWithWaybill($workflow, $transaction, $operator);

        $this->assertNull($transaction->fresh()->arrived_at);

        $this->actingAs($operator, 'web')
            ->patch(route('transactions.send-to-weighing', $transaction), [
                'arrived_at' => now('Asia/Jakarta')->format('Y-m-d\TH:i'),
            ])
            ->assertRedirect();

        $transaction->refresh();
        $this->assertSame(TransactionStatus::AwaitingWeighing, $transaction->status);
        $this->assertSame($operator->id, $transaction->arrived_by);
        $this->assertSame(180, $transaction->arrival_delay_minutes);
        $this->assertNotNull($transaction->arrived_at);

        $transaction->invoices()->create([
            'service_cost' => '123.45',
            'recorded_by' => $operator->id,
        ]);

        $this->assertTrue($supervisor->hasPermission('invoices.reports'));
        $this->assertFalse($supervisor->hasPermission('invoices.manage'));
        $this->actingAs($supervisor, 'web')
            ->get(route('reports.index'))
            ->assertOk()
            ->assertSee('PERFORMA VENDOR')
            ->assertSee('180')
            ->assertSee('123,45')
            ->assertSee('Kedatangan terlambat');
    }

    public function test_tonnage_report_can_be_filtered_to_transactions_with_document_difference(): void
    {
        Storage::fake('transport_documents');
        [$operator, $weigher, $supervisor, $transaction] = $this->createWorkflowFixture();
        $workflow = app(TransportWorkflow::class);
        $this->markInTransitWithWaybill($workflow, $transaction, $operator);
        $workflow->sendToWeighing($transaction, $operator);
        $this->recordWeighingPair($workflow, $transaction, $weigher, [
            'tare_weight' => '100.000',
            'gross_weight' => '500.000',
            'ticket_prefix' => 'TICKET-DIFFERENCE-FILTER',
        ]);

        $this->actingAs($supervisor, 'web')
            ->get(route('reports.index', ['tonnage_difference' => 'different']))
            ->assertOk()
            ->assertSee($transaction->transaction_number)
            ->assertSee('Hanya ada selisih');
    }

    public function test_gross_must_wait_for_tare_verification_and_completed_loading(): void
    {
        Storage::fake('transport_documents');
        [$operator, $weigher, , $transaction] = $this->createWorkflowFixture();
        $workflow = app(TransportWorkflow::class);
        $this->markInTransitWithWaybill($workflow, $transaction, $operator);
        $workflow->sendToWeighing($transaction, $operator);

        try {
            $workflow->recordGross($transaction, [
                'gross_weight' => '18000.000',
                'gross_weighed_at' => now()->subMinute(),
                'gross_ticket_reference' => null,
                'evidence_path' => '1/gross-proof.pdf',
            ], $weigher);

            $this->fail('Gross weight must not be recorded before tare.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('transaction', $exception->errors());
        }

        $workflow->recordTare($transaction, [
            'tare_weight' => '8000.000',
            'tare_ticket_reference' => null,
            'evidence_path' => '1/tare-proof.pdf',
        ], $weigher);
        $this->assertSame(TransactionStatus::AwaitingTareVerification, $transaction->fresh()->status);

        try {
            $workflow->markLoadingComplete($transaction->fresh(), $operator);
            $this->fail('Loading must wait until tare has been verified.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('transaction', $exception->errors());
        }

        $workflow->verifyTare($transaction->fresh(), $transaction->currentWeighing()->firstOrFail(), $weigher);
        try {
            $workflow->recordGross($transaction->fresh(), [
                'gross_weight' => '18000.000',
                'gross_ticket_reference' => null,
                'evidence_path' => '1/gross-proof-too-early.pdf',
            ], $weigher);
            $this->fail('Gross weight must wait until loading is marked complete.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('transaction', $exception->errors());
        }

        $workflow->markLoadingComplete($transaction->fresh(), $operator);
        $this->assertSame(TransactionStatus::AwaitingGrossWeighing, $transaction->fresh()->status);
        $record = $workflow->recordGross($transaction->fresh(), [
            'gross_weight' => '18000.000',
            'gross_weighed_at' => now()->subDays(2),
            'gross_ticket_reference' => 'IGNORED-TICKET',
            'evidence_path' => '1/gross-proof.pdf',
        ], $weigher);
        $this->assertSame('18000.000', $record->gross_weight);
        $this->assertNull($record->gross_ticket_reference);
        $this->assertGreaterThanOrEqual($record->tare_weighed_at->timestamp, $record->gross_weighed_at->timestamp);
    }

    public function test_supervisor_correction_preserves_weighing_times_recalculates_netto_and_requires_reapproval(): void
    {
        Storage::fake('transport_documents');
        [$operator, $weigher, $supervisor, $transaction] = $this->createWorkflowFixture();
        $workflow = app(TransportWorkflow::class);
        $this->markInTransitWithWaybill($workflow, $transaction, $operator);
        $workflow->sendToWeighing($transaction, $operator);
        $record = $this->recordWeighingPair($workflow, $transaction, $weigher, [
            'tare_weight' => '100.000',
            'gross_weight' => '500.000',
            'ticket_prefix' => 'TICKET-SUPERVISOR-CORRECTION',
        ]);
        $tareWeighedAt = $record->tare_weighed_at;
        $grossWeighedAt = $record->gross_weighed_at;
        $documents = app(WeighingResultDocumentService::class);
        $originalTareDocument = $documents->persistSnapshot($transaction->fresh(), $record, 'tare');

        $workflow->decideApproval($transaction->fresh(), ApprovalDecision::Approved, null, $supervisor);
        $corrected = $workflow->correctWeighing(
            $transaction->fresh(),
            $record,
            'tare',
            '120.000',
            'Koreksi hasil ukur tara supervisor.',
            $supervisor,
        );

        $this->assertSame('380.000', $corrected->net_weight);
        $this->assertSame($tareWeighedAt->toISOString(), $corrected->tare_weighed_at->toISOString());
        $this->assertSame($grossWeighedAt->toISOString(), $corrected->gross_weighed_at->toISOString());
        $this->assertNotNull($corrected->tare_corrected_at);
        $this->assertSame($supervisor->id, $corrected->tare_corrected_by);
        $this->assertSame(TransactionStatus::ReverificationRequired, $transaction->fresh()->status);
        $this->assertSame(0.0, app(OperationalTonnageSummary::class)->byWasteCategory()['B3']['actual']);
        $correctedTareDocument = $documents->persistSnapshot($transaction->fresh(), $corrected, 'tare');
        $this->assertNotSame($originalTareDocument['path'], $correctedTareDocument['path']);
        $this->assertSame(1, $originalTareDocument['archive_version']);
        $this->assertSame(2, $correctedTareDocument['archive_version']);
        Storage::disk('transport_documents')->assertExists($originalTareDocument['path']);
        Storage::disk('transport_documents')->assertExists($correctedTareDocument['path']);

        $audit = AuditLog::query()->where('event', 'weighing.value_corrected')->firstOrFail();
        $this->assertSame('tare', data_get($audit->properties, 'stage'));
        $this->assertSame('100.000', data_get($audit->properties, 'old_value'));
        $this->assertSame('120.000', data_get($audit->properties, 'new_value'));
        $this->assertSame(Role::Supervisor->value, data_get($audit->properties, 'role'));
        $this->assertSame('Koreksi hasil ukur tara supervisor.', $audit->reason);

        $newApproval = $workflow->decideApproval(
            $transaction->fresh(),
            ApprovalDecision::Approved,
            null,
            $supervisor,
        );

        $this->assertSame('380.000', $newApproval->actual_tonnage);
        $this->assertSame(2, $transaction->approvals()->count());
        $this->assertSame(TransactionStatus::Approved, $transaction->fresh()->status);
        $this->assertSame(380.0, app(OperationalTonnageSummary::class)->byWasteCategory()['B3']['actual']);
    }

    public function test_supervisor_rejection_returns_result_for_weigher_correction_and_verification(): void
    {
        Storage::fake('transport_documents');
        [$operator, $weigher, $supervisor, $transaction] = $this->createWorkflowFixture();
        $workflow = app(TransportWorkflow::class);
        $this->markInTransitWithWaybill($workflow, $transaction, $operator);
        $workflow->sendToWeighing($transaction, $operator);
        $record = $this->recordWeighingPair($workflow, $transaction, $weigher, [
            'tare_weight' => '100.000',
            'gross_weight' => '500.000',
            'ticket_prefix' => 'TICKET-SUPERVISOR-REJECTION',
        ]);

        $workflow->decideApproval(
            $transaction->fresh(),
            ApprovalDecision::Rejected,
            'Nilai bruto tidak sesuai bukti.',
            $supervisor,
        );
        $this->assertSame(TransactionStatus::SupervisorRejected, $transaction->fresh()->status);

        $corrected = $workflow->correctWeighing(
            $transaction->fresh(),
            $record,
            'gross',
            '550.000',
            'Koreksi sesuai tiket timbang.',
            $weigher,
        );
        $this->assertSame('450.000', $corrected->net_weight);
        $this->assertNull($corrected->gross_verified_at);
        $this->assertSame(TransactionStatus::AwaitingGrossVerification, $transaction->fresh()->status);

        $workflow->verifyGross($transaction->fresh(), $corrected, $weigher);
        $workflow->decideApproval(
            $transaction->fresh(),
            ApprovalDecision::Approved,
            null,
            $supervisor,
        );
        $this->assertSame(TransactionStatus::Approved, $transaction->fresh()->status);
        $this->assertSame(2, $transaction->approvals()->count());
    }

    public function test_supervisor_receives_completed_weighing_for_required_approval(): void
    {
        Storage::fake('transport_documents');
        [$operator, $weigher, $supervisor, $transaction] = $this->createWorkflowFixture();
        $workflow = app(TransportWorkflow::class);
        $this->markInTransitWithWaybill($workflow, $transaction, $operator, keepActiveWaybill: true);
        $workflow->sendToWeighing($transaction, $operator);
        $this->recordWeighingPair($workflow, $transaction, $weigher, [
            'tare_weight' => '100.000',
            'gross_weight' => '500.000',
            'ticket_prefix' => 'TICKET-MONITORING',
        ]);
        foreach ($transaction->latestDocuments()->get() as $document) {
            if ($document->verification_status === 'pending') {
                $workflow->verifyDocument($document, true, null, $supervisor);
            }
        }
        $this->assertSame(TransactionStatus::AwaitingApproval, $transaction->fresh()->status);
        $this->assertSame(0, $transaction->approvals()->count());
        $this->assertDatabaseMissing('audit_logs', [
            'subject_type' => $transaction->getMorphClass(),
            'subject_id' => $transaction->id,
            'event' => 'transport.submitted_for_monitoring',
        ]);
        $this->actingAs($supervisor, 'web')
            ->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertDontSee('TINJAUAN SUPERVISOR')
            ->assertSee('Setujui hasil timbang')
            ->assertDontSee('Verifikasi Tara terbaru')
            ->assertDontSee('Minta revisi')
            ->assertDontSee('Tolak transaksi ini')
            ->assertDontSee('Catatan keputusan')
            ->assertDontSee('name="decision"')
            ->assertDontSee('Tonase Netto tersedia di rekapitulasi.');

        $this->actingAs($supervisor, 'web')
            ->post(route('supervisor.approvals.decide', $transaction))
            ->assertRedirect(route('supervisor.approvals.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame(TransactionStatus::Approved, $transaction->fresh()->status);
    }

    public function test_supervisor_web_corrections_keep_weighing_stages_complete_and_allow_approval_without_decision_field(): void
    {
        Storage::fake('transport_documents');

        foreach ([
            'tare' => ['weight' => '120', 'net' => '380.000', 'plate' => 'TEST-TARE', 'iml' => '44189762'],
            'gross' => ['weight' => '550', 'net' => '450.000', 'plate' => 'TEST-GROSS', 'iml' => '44189763'],
        ] as $stage => $correction) {
            [$operator, $weigher, $supervisor, $transaction] = $this->createWorkflowFixture($correction['plate'], $correction['iml']);
            $workflow = app(TransportWorkflow::class);
            $this->markInTransitWithWaybill($workflow, $transaction, $operator);
            $workflow->sendToWeighing($transaction, $operator);
            $record = $this->recordWeighingPair($workflow, $transaction, $weigher, [
                'tare_weight' => '100.000',
                'gross_weight' => '500.000',
                'ticket_prefix' => 'TICKET-SUPERVISOR-WEB-'.$stage,
            ]);
            $workflow->decideApproval($transaction->fresh(), ApprovalDecision::Approved, null, $supervisor);

            $this->actingAs($supervisor, 'web')
                ->patch(route('weighing.correct', [$transaction, $record]), [
                    'stage' => $stage,
                    'weight' => $correction['weight'],
                ])
                ->assertSessionHasNoErrors()
                ->assertSessionHas('status', $stage === 'tare'
                    ? 'Perubahan Tara berhasil disimpan. Periksa hasil terbaru sebelum persetujuan akhir.'
                    : 'Perubahan Bruto berhasil disimpan. Periksa Bruto dan Netto terbaru sebelum persetujuan akhir.');

            $correctedRecord = $record->fresh();
            $this->assertSame($correction['net'], $correctedRecord->net_weight);
            $verificationField = $stage === 'tare' ? 'tare_verified_at' : 'gross_verified_at';
            $this->assertNull($correctedRecord->{$verificationField});
            $this->assertSame(TransactionStatus::ReverificationRequired, $transaction->fresh()->status);

            $timeline = app(TransportProgressTimeline::class)->for($transaction->fresh());
            $this->assertSame('completed', $timeline[4]['status']);
            $this->assertSame('completed', $timeline[6]['status']);
            $this->assertSame('active', $timeline[8]['status']);
            $this->assertSame('Persetujuan Supervisor', $timeline[8]['title']);

            $this->actingAs($supervisor, 'web')
                ->get(route('transactions.show', $transaction))
                ->assertOk()
                ->assertSee('Setujui hasil timbang')
                ->assertDontSee('Tinjauan Supervisor')
                ->assertDontSee('Catatan keputusan')
                ->assertDontSee('Minta revisi')
                ->assertDontSee('Tolak transaksi ini')
                ->assertDontSee('name="decision"');

            $this->actingAs($supervisor, 'web')
                ->post(route('supervisor.approvals.decide', $transaction))
                ->assertRedirect(route('supervisor.approvals.index'))
                ->assertSessionHasNoErrors();

            $latestApproval = $transaction->approvals()->latest('id')->firstOrFail();
            $this->assertSame($correction['net'], $latestApproval->actual_tonnage);
            $this->assertSame(TransactionStatus::Approved, $transaction->fresh()->status);

            foreach ([$operator, $weigher, $supervisor] as $user) {
                $this->actingAs($user, 'web')
                    ->get(route('transactions.show', $transaction))
                    ->assertOk()
                    ->assertViewHas('progressTimeline', static fn (array $timeline): bool => $timeline[4]['status'] === 'completed'
                        && $timeline[6]['status'] === 'completed'
                        && $timeline[8]['status'] === 'completed');
            }

            $this->actingAs($supervisor, 'web')
                ->get(route('transactions.show', $transaction))
                ->assertOk()
                ->assertSee('Lihat Dokumen Timbang 1')
                ->assertSee('Unduh Dokumen Timbang 1')
                ->assertSee('Lihat Dokumen Timbang 2')
                ->assertSee('Unduh Dokumen Timbang 2');

            $this->actingAs($supervisor, 'web')
                ->patch(route('weighing.correct', [$transaction, $record]), [
                    'stage' => $stage,
                    'weight' => '-1',
                ])
                ->assertSessionHasErrors('weight');
        }
    }

    public function test_weight_correction_is_separate_from_normal_transport_progress(): void
    {
        Storage::fake('transport_documents');
        [$operator, $weigher, , $transaction] = $this->createWorkflowFixture();
        $workflow = app(TransportWorkflow::class);
        $this->markInTransitWithWaybill($workflow, $transaction, $operator);
        $workflow->sendToWeighing($transaction, $operator);

        $record = $this->recordWeighingPair($workflow, $transaction, $weigher, [
            'tare_weight' => '100.000',
            'gross_weight' => '500.000',
            'ticket_prefix' => 'TICKET-CORRECTION',
        ]);

        try {
            $workflow->requestWeighingCorrection(
                $transaction->fresh(),
                $record,
                'Pemeriksaan koreksi untuk pengujian.',
                $weigher,
            );
            $this->fail('A correction request must not be required for ordinary weighing progress.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('transaction', $exception->errors());
        }

        $this->assertSame(TransactionStatus::AwaitingApproval, $transaction->fresh()->status);
        $this->assertSame(0, $transaction->correctionRequests()->count());
        $this->assertSame(WeighingRecordStatus::Current, $record->fresh()->status);
    }

    public function test_only_latest_document_versions_must_be_verified_before_approval(): void
    {
        Storage::fake('transport_documents');
        [$operator, $weigher, $supervisor, $transaction] = $this->createWorkflowFixture();
        $workflow = app(TransportWorkflow::class);
        $this->markInTransitWithWaybill($workflow, $transaction, $operator);
        $workflow->sendToWeighing($transaction, $operator);
        $this->recordWeighingPair($workflow, $transaction, $weigher, [
            'tare_weight' => '100.000',
            'gross_weight' => '500.000',
            'ticket_prefix' => 'TICKET-DOCUMENT',
        ]);

        $oldDocument = $transaction->documents()->create([
            'document_type' => 'manifest',
            'original_name' => 'manifest-old.pdf',
            'storage_path' => '1/manifest-old.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 100,
            'uploaded_by' => $operator->id,
            'verification_status' => 'pending',
        ]);
        $latestDocument = $transaction->documents()->create([
            'document_type' => 'manifest',
            'original_name' => 'manifest-new.pdf',
            'storage_path' => '1/manifest-new.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 100,
            'uploaded_by' => $operator->id,
            'verification_status' => 'pending',
        ]);
        $transaction->update(['status' => TransactionStatus::AwaitingApproval]);

        try {
            $workflow->verifyDocument($oldDocument, true, null, $supervisor);
            $this->fail('A superseded document version should not be verifiable.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('document', $exception->errors());
        }

        try {
            $workflow->decideApproval($transaction->fresh(), ApprovalDecision::Approved, null, $supervisor);
            $this->fail('Approval should wait for verification of the latest document version.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('documents', $exception->errors());
        }

        $workflow->verifyDocument($latestDocument, true, null, $supervisor);
        $approval = $workflow->decideApproval($transaction->fresh(), ApprovalDecision::Approved, null, $supervisor);

        $this->assertSame(ApprovalDecision::Approved, $approval->decision);
        $this->assertSame(1, $transaction->latestDocuments()->where('document_type', 'manifest')->count());
    }

    public function test_transactions_are_immutable_after_approval(): void
    {
        Storage::fake('transport_documents');
        [$operator, $weigher, $supervisor, $transaction] = $this->createWorkflowFixture();
        $workflow = app(TransportWorkflow::class);
        $this->markInTransitWithWaybill($workflow, $transaction, $operator);
        $workflow->sendToWeighing($transaction, $operator);
        $this->recordWeighingPair($workflow, $transaction, $weigher, [
            'tare_weight' => '100.000',
            'gross_weight' => '500.000',
            'ticket_prefix' => 'TICKET-IMMUTABLE',
        ]);
        $transaction->update(['status' => TransactionStatus::AwaitingApproval]);
        $workflow->decideApproval($transaction, ApprovalDecision::Approved, null, $supervisor);

        $this->expectException(ValidationException::class);

        $workflow->updateTransaction($transaction->fresh(), [
            'document_tonnage' => '999.000',
        ], $operator);
    }

    public function test_vehicle_cannot_be_changed_after_weighing_has_started(): void
    {
        Storage::fake('transport_documents');
        [$operator, $weigher, $supervisor, $transaction] = $this->createWorkflowFixture();
        $workflow = app(TransportWorkflow::class);
        $this->markInTransitWithWaybill($workflow, $transaction, $operator);
        $workflow->sendToWeighing($transaction, $operator);
        $this->recordWeighingPair($workflow, $transaction, $weigher, [
            'tare_weight' => '100.000',
            'gross_weight' => '500.000',
            'ticket_prefix' => 'TICKET-VEHICLE-LOCK',
        ]);
        $transaction->update(['status' => TransactionStatus::AwaitingApproval]);
        $workflow->decideApproval(
            $transaction->fresh(),
            ApprovalDecision::RevisionRequired,
            'Periksa kembali kendaraan yang tercatat.',
            $supervisor,
        );

        $replacementVendor = Vendor::create(['name' => 'Vendor Pengganti Uji', 'is_active' => true]);
        $replacementVehicle = Vehicle::create([
            'vendor_id' => $replacementVendor->id,
            'plate_number' => 'TEST-002',
            'is_active' => true,
        ]);

        try {
            $workflow->updateTransaction($transaction->fresh(), [
                'vendor_id' => $replacementVendor->id,
                'vehicle_id' => $replacementVehicle->id,
            ], $operator);

            $this->fail('A weighed transaction must remain bound to its recorded vehicle.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('vehicle_id', $exception->errors());
        }

        $this->assertSame($transaction->vehicle_id, $transaction->fresh()->vehicle_id);
        $this->assertSame($transaction->vehicle_id, $transaction->currentWeighing()->first()->weighed_vehicle_id);
    }

    public function test_tonnage_summary_excludes_approved_transactions_without_completed_weighing(): void
    {
        Storage::fake('transport_documents');
        [$operator, $weigher, $supervisor, $transaction] = $this->createWorkflowFixture();
        $workflow = app(TransportWorkflow::class);
        $this->markInTransitWithWaybill($workflow, $transaction, $operator);
        $workflow->sendToWeighing($transaction, $operator);
        $this->recordWeighingPair($workflow, $transaction, $weigher, [
            'tare_weight' => '100.000',
            'gross_weight' => '500.000',
            'ticket_prefix' => 'TICKET-REPORT-COMPLETE',
        ]);
        $transaction->update(['status' => TransactionStatus::AwaitingApproval]);
        $approval = $workflow->decideApproval(
            $transaction->fresh(),
            ApprovalDecision::Approved,
            null,
            $supervisor,
        );
        $this->assertSame('-500.000', $approval->tonnage_difference);

        $incomplete = TransportTransaction::create([
            'transaction_number' => 'TRX-APPROVED-WITHOUT-WEIGHING',
            'scheduled_at' => now(),
            'vendor_id' => $transaction->vendor_id,
            'vehicle_id' => $transaction->vehicle_id,
            'waste_type_id' => $transaction->waste_type_id,
            'origin_location_id' => $transaction->origin_location_id,
            'destination_location_id' => $transaction->destination_location_id,
            'document_tonnage' => '7000.000',
            'status' => TransactionStatus::Approved,
            'created_by' => $operator->id,
        ]);

        $summary = app(OperationalTonnageSummary::class)->byWasteCategory();

        $this->assertSame(400.0, $summary['B3']['actual']);
        $this->assertSame(900.0, $summary['B3']['document']);
        $this->assertSame(-500.0, $summary['B3']['difference']);
        $this->assertSame(TransactionStatus::Approved, $incomplete->fresh()->status);
    }

    public function test_waybill_and_weighing_require_supervisor_approval_before_final_tonnage(): void
    {
        Storage::fake('transport_documents');
        [$operator, $weigher, $supervisor, $transaction] = $this->createWorkflowFixture();
        $workflow = app(TransportWorkflow::class);
        $this->actingAs($operator, 'web')
            ->post(route('transactions.documents.store', $transaction), [
                'document_type' => 'Surat Jalan',
                'document' => UploadedFile::fake()->create('surat-jalan.pdf', 20, 'application/pdf'),
            ])
            ->assertRedirect(route('transactions.show', $transaction));
        $workflow->markInTransit($transaction->fresh(), $operator);
        $workflow->sendToWeighing($transaction, $operator);
        $this->recordWeighingPair($workflow, $transaction, $weigher, [
            'tare_weight' => '100.000',
            'gross_weight' => '500.000',
            'ticket_prefix' => 'TICKET-COMPLETION',
        ]);

        $completed = $transaction->fresh();
        $this->assertSame(TransactionStatus::AwaitingApproval, $completed->status);
        $this->assertNull($completed->completed_at);
        $this->assertNull($completed->completed_by);
        $this->assertDatabaseMissing('audit_logs', [
            'subject_type' => $transaction->getMorphClass(),
            'subject_id' => $transaction->id,
            'event' => 'transport.submitted_for_monitoring',
        ]);
        $this->assertSame(0.0, app(OperationalTonnageSummary::class)->byWasteCategory()['B3']['actual']);
        $this->actingAs($supervisor, 'web')
            ->get(route('reports.index'))
            ->assertOk()
            ->assertViewHas('reportableTransactionCount', 0);
        $waybill = $transaction->documents()->firstOrFail();

        $this->actingAs($operator, 'web')
            ->delete(route('transactions.documents.archive', [$transaction, $waybill]))
            ->assertSessionHasErrors('document');
        $this->assertNull($waybill->fresh()->archived_at);

        $this->actingAs($supervisor, 'web')
            ->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('Progress Pengangkutan')
            ->assertSee('Nomor IML resmi: 44189761')
            ->assertSee('Pemuatan ditandai selesai.')
            ->assertSee('Dilakukan oleh: Petugas Timbang sebelum limbah dimuat.')
            ->assertSee('Dilakukan oleh: Petugas Operasional setelah kendaraan ditimbang')
            ->assertSee('Invoice belum dicatat')
            ->assertSee('vendor mengirim invoice atau surat tagihan')
            ->assertDontSee('TINJAUAN SUPERVISOR')
            ->assertSee('Setujui hasil timbang')
            ->assertDontSee('Tonase Netto tersedia di rekapitulasi.');
    }

    public function test_weighing_result_pdf_is_generated_from_versioned_measurements_and_is_permission_protected(): void
    {
        Storage::fake('transport_documents');
        [$operator, $weigher, $supervisor, $transaction] = $this->createWorkflowFixture();
        $workflow = app(TransportWorkflow::class);
        $this->markInTransitWithWaybill($workflow, $transaction, $operator);
        $workflow->sendToWeighing($transaction, $operator);
        $record = $this->recordWeighingPair($workflow, $transaction, $weigher, [
            'tare_weight' => '100.000',
            'gross_weight' => '500.000',
            'ticket_prefix' => 'TICKET-RESULT-DOCUMENT',
        ]);

        $this->actingAs($supervisor, 'web')
            ->get(route('weighing.result-document', [$transaction, $record]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'inline; filename="hasil-timbang-'.$transaction->transaction_number.'-v1.pdf"')
            ->assertSee('%PDF', false);

        $this->get(route('weighing.result-document', [$transaction, $record, 'download' => 1]))
            ->assertOk()
            ->assertHeader('content-disposition', 'attachment; filename="hasil-timbang-'.$transaction->transaction_number.'-v1.pdf"');

        $renderedDocument = view('workspace.documents.weighing-result', [
            'transaction' => $transaction->fresh(['vendor', 'vehicle', 'wasteType', 'origin', 'destination']),
            'record' => $record->fresh(['tareWeigher', 'grossWeigher', 'weigher']),
            'approval' => null,
            'correction' => null,
            'stage' => 'gross',
            'document_version' => 'WBT-'.$transaction->transaction_number.'-v'.$record->version.'-gross',
            'recorded_at' => $record->updated_at,
            'generated_at' => now(),
            'is_tare_snapshot' => false,
            'transport_snapshot' => app(TransportSnapshotService::class)->resolve($transaction),
            'verification_status' => 'Belum diverifikasi Supervisor',
            'verificationStatus' => 'Belum diverifikasi Supervisor',
        ])->render();
        $this->assertStringContainsString('<h1>Dokumen Timbang 2</h1>', $renderedDocument);
        $this->assertStringNotContainsString('Dokumen Timbang 2 · Bruto', $renderedDocument);
        $this->assertStringContainsString('<th>Tara (Kg)</th><td>100</td>', $renderedDocument);
        $this->assertStringContainsString('<th>Bruto (Kg)</th><td>500</td>', $renderedDocument);
        $this->assertStringContainsString('<th>Netto (Bruto', $renderedDocument);
        $this->assertStringContainsString('<strong>400</strong>', $renderedDocument);
        $this->assertStringContainsString('Belum diverifikasi Supervisor', $renderedDocument);
        $this->assertStringContainsString('<th>Status verifikasi</th><td>Belum diverifikasi Supervisor</td>', $renderedDocument);
        $this->assertStringNotContainsString('Perusahaan asal', $renderedDocument);
        $this->assertStringNotContainsString('Perusahaan tujuan', $renderedDocument);
        $this->assertStringNotContainsString('Tempat asal', $renderedDocument);

        $weighingDocuments = app(WeighingResultDocumentService::class);
        $artifact = $weighingDocuments->persistSnapshot($transaction, $record, 'gross');
        $metadataPath = $artifact['path'].'.metadata.json';
        $disk = Storage::disk('transport_documents');
        $metadata = json_decode($disk->get($metadataPath), true, flags: JSON_THROW_ON_ERROR);
        unset($metadata['presentation_version']);
        $disk->put($metadataPath, json_encode($metadata, JSON_THROW_ON_ERROR));

        $refreshedPdf = $weighingDocuments->render($transaction, $record, 'gross');
        $refreshedMetadata = json_decode($disk->get($metadataPath), true, flags: JSON_THROW_ON_ERROR);

        $this->assertStringStartsWith('%PDF', $refreshedPdf);
        $this->assertSame(5, $refreshedMetadata['presentation_version']);

        $unauthorizedUser = User::factory()->create([
            'role' => Role::Operational,
            'is_active' => true,
        ]);
        $permissionIds = AccessPermission::query()
            ->pluck('id')
            ->all();
        $unauthorizedUser->permissionOverrides()->sync(array_fill_keys(
            $permissionIds,
            ['is_granted' => false],
        ));
        $unauthorizedUser->clearPermissionCache();
        $this->assertFalse($unauthorizedUser->hasPermission('transactions.view'));
        $this->assertFalse($unauthorizedUser->hasPermission('weighing.access'));
        $this->assertFalse($unauthorizedUser->hasPermission('weighing.record'));

        $this->actingAs($unauthorizedUser, 'web')
            ->get(route('weighing.result-document', [$transaction, $record]))
            ->assertForbidden();
    }

    public function test_documents_can_be_previewed_replaced_and_archived_without_losing_history(): void
    {
        Storage::fake('transport_documents');
        [$operator, , $supervisor, $transaction] = $this->createWorkflowFixture();

        $this->actingAs($operator, 'web')
            ->post(route('transactions.documents.store', $transaction), [
                'document_type' => 'Surat Jalan',
                'document' => UploadedFile::fake()->createWithContent('surat-jalan.pdf', 'old document proof'),
            ])
            ->assertRedirect(route('transactions.show', $transaction));

        $firstDocument = $transaction->documents()->firstOrFail();
        Storage::disk('transport_documents')->assertExists($firstDocument->storage_path);

        $this->actingAs($operator, 'web')
            ->get(route('transactions.documents.preview', [$transaction, $firstDocument]))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename="surat-jalan.pdf"');

        $this->actingAs($operator, 'web')
            ->post(route('transactions.documents.replace', [$transaction, $firstDocument]), [
                'document' => UploadedFile::fake()->createWithContent('surat-jalan-terbaru.pdf', 'replacement proof'),
            ])
            ->assertRedirect(route('transactions.show', $transaction));

        $replacement = $transaction->documents()->latest('id')->firstOrFail();
        $this->assertNotSame($firstDocument->id, $replacement->id);
        $this->assertSame(2, $transaction->documents()->count());
        Storage::disk('transport_documents')->assertExists($firstDocument->storage_path);
        Storage::disk('transport_documents')->assertExists($replacement->storage_path);

        $this->actingAs($supervisor, 'web')
            ->delete(route('transactions.documents.archive', [$transaction, $replacement]))
            ->assertForbidden();

        $this->actingAs($operator, 'web')
            ->delete(route('transactions.documents.archive', [$transaction, $replacement]))
            ->assertRedirect();

        $this->assertNotNull($replacement->fresh()->archived_at);
        $this->assertSame($firstDocument->id, $transaction->fresh()->latestDocuments()->firstOrFail()->id);
        Storage::disk('transport_documents')->assertExists($replacement->storage_path);

        $this->actingAs($operator, 'web')
            ->get(route('transactions.documents.download', [$transaction, $replacement]))
            ->assertDownload('surat-jalan-terbaru.pdf');
    }

    public function test_web_weighing_revisions_repeat_reset_verification_and_archive_updated_pdfs(): void
    {
        Storage::fake('transport_documents');
        [$operator, $weigher, $supervisor, $transaction] = $this->createWorkflowFixture();
        $workflow = app(TransportWorkflow::class);
        $this->markInTransitWithWaybill($workflow, $transaction, $operator);
        $workflow->sendToWeighing($transaction, $operator);

        $this->actingAs($weigher, 'web')
            ->post(route('weighing.store', $transaction), ['tare_weight' => '1000'])
            ->assertRedirect(route('transactions.show', $transaction));

        $record = $transaction->currentWeighing()->firstOrFail();
        $originalTareTime = $record->tare_weighed_at;
        $initialTareDocument = $record->resultDocuments()->where('stage', 'tare')->firstOrFail();
        $this->assertSame('1000.000', $record->tare_weight);
        Storage::disk('transport_documents')->assertExists($initialTareDocument->storage_path);

        $this->actingAs($weigher, 'web')
            ->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('value="1.000"', false)
            ->assertDontSee('Alasan koreksi wajib')
            ->assertDontSee('Ganti bukti Tara')
            ->assertDontSee('Ganti bukti Bruto');

        $this->actingAs($weigher, 'web')
            ->patch(route('weighing.verify-tare', [$transaction, $record]))
            ->assertRedirect();
        $this->assertNotNull($record->fresh()->tare_verified_at);

        $this->actingAs($weigher, 'web')
            ->patch(route('weighing.correct', [$transaction, $record]), [
                'stage' => 'tare',
                'weight' => '1.050',
            ])
            ->assertRedirect();

        $record->refresh();
        $this->assertSame('1050.000', $record->tare_weight);
        $this->assertNull($record->tare_verified_at);
        $this->assertNull($record->tare_verified_by);
        $this->assertSame($originalTareTime->toISOString(), $record->tare_weighed_at->toISOString());
        $this->assertSame(TransactionStatus::AwaitingTareVerification, $transaction->fresh()->status);
        $revisedTareDocument = $record->resultDocuments()->where('stage', 'tare')->latest('version')->firstOrFail();
        $this->assertGreaterThan($initialTareDocument->version, $revisedTareDocument->version);
        Storage::disk('transport_documents')->assertExists($initialTareDocument->storage_path);
        Storage::disk('transport_documents')->assertExists($revisedTareDocument->storage_path);

        $this->actingAs($weigher, 'web')
            ->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('value="1.050"', false)
            ->assertSee('Angka Tara diubah')
            ->assertSee('1.000 Kg menjadi 1.050 Kg')
            ->assertDontSee('weighing.value_corrected')
            ->assertDontSee('awaiting_tare_verification');

        $this->actingAs($weigher, 'web')
            ->patch(route('weighing.verify-tare', [$transaction, $record]))
            ->assertRedirect();
        $workflow->markLoadingComplete($transaction->fresh(), $operator);

        $this->actingAs($weigher, 'web')
            ->post(route('weighing.store', $transaction), ['gross_weight' => '5000'])
            ->assertRedirect(route('transactions.show', $transaction));
        $record->refresh();
        $this->assertSame('3950.000', $record->net_weight);
        $initialGrossDocument = $record->resultDocuments()->where('stage', 'gross')->firstOrFail();

        $this->actingAs($weigher, 'web')
            ->patch(route('weighing.correct', [$transaction, $record]), [
                'stage' => 'gross',
                'weight' => '5100',
            ])
            ->assertRedirect();
        $record->refresh();
        $this->assertSame('5100.000', $record->gross_weight);
        $this->assertSame('4050.000', $record->net_weight);
        $this->assertNull($record->gross_verified_at);
        $this->assertSame(TransactionStatus::AwaitingGrossVerification, $transaction->fresh()->status);
        $updatedGrossDocument = $record->resultDocuments()->where('stage', 'gross')->latest('version')->firstOrFail();
        $this->assertGreaterThan($initialGrossDocument->version, $updatedGrossDocument->version);
        Storage::disk('transport_documents')->assertExists($initialGrossDocument->storage_path);
        Storage::disk('transport_documents')->assertExists($updatedGrossDocument->storage_path);

        $this->actingAs($weigher, 'web')
            ->patch(route('weighing.verify-gross', [$transaction, $record]))
            ->assertRedirect();

        $this->actingAs($supervisor, 'web')
            ->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('value="1.050"', false)
            ->assertSee('value="5.100"', false)
            ->assertSee('4.050')
            ->assertDontSee('TINJAUAN SUPERVISOR')
            ->assertSee('Setujui hasil timbang');

        $this->actingAs($supervisor, 'web')
            ->patch(route('weighing.correct', [$transaction, $record]), [
                'stage' => 'tare',
                'weight' => '1100',
            ])
            ->assertRedirect();
        $record->refresh();
        $this->assertSame('4000.000', $record->net_weight);
        $this->assertNull($record->tare_verified_at);
        $this->assertNull($record->gross_verified_at);
        $this->assertSame(TransactionStatus::ReverificationRequired, $transaction->fresh()->status);

        $this->actingAs($supervisor, 'web')
            ->patch(route('weighing.correct', [$transaction, $record]), [
                'stage' => 'gross',
                'weight' => '5200',
            ])
            ->assertRedirect();
        $record->refresh();
        $this->assertSame('1100.000', $record->tare_weight);
        $this->assertSame('5200.000', $record->gross_weight);
        $this->assertSame('4100.000', $record->net_weight);
        $this->assertSame(TransactionStatus::ReverificationRequired, $transaction->fresh()->status);
        $timeline = app(\App\Services\TransportProgressTimeline::class)->for($transaction->fresh());
        $this->assertSame('completed', $timeline[4]['status']);
        $this->assertSame('completed', $timeline[6]['status']);
        $this->assertSame('active', $timeline[8]['status']);
        $this->actingAs($supervisor, 'web')
            ->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertDontSee('TINJAUAN SUPERVISOR')
            ->assertDontSee('Verifikasi Tara terbaru')
            ->assertDontSee('Verifikasi Bruto dan Netto terbaru')
            ->assertSee('Setujui hasil timbang');
        $this->assertSame(0.0, app(OperationalTonnageSummary::class)->byWasteCategory()['B3']['actual']);
        $this->assertFalse($transaction->fresh()->isReadyForVendorInvoice());

        foreach ($transaction->latestDocuments()->get() as $document) {
            if ($document->verification_status === 'pending') {
                $workflow->verifyDocument($document, true, null, $supervisor);
            }
        }
        $this->actingAs($supervisor, 'web')
            ->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertDontSee('TINJAUAN SUPERVISOR')
            ->assertSee('Setujui hasil timbang');
        $this->actingAs($supervisor, 'web')
            ->post(route('supervisor.approvals.decide', $transaction), ['decision' => 'approved'])
            ->assertRedirect(route('supervisor.approvals.index'));

        $approval = $transaction->approvals()->latest('id')->firstOrFail();
        $this->assertSame('4100.000', $approval->actual_tonnage);
        $this->assertSame(TransactionStatus::Approved, $transaction->fresh()->status);
        $this->assertSame(4100.0, app(OperationalTonnageSummary::class)->byWasteCategory()['B3']['actual']);

        $tareDocuments = $record->fresh()->resultDocuments()->where('stage', 'tare')->orderBy('version')->get();
        $grossDocuments = $record->fresh()->resultDocuments()->where('stage', 'gross')->orderBy('version')->get();
        $this->assertGreaterThan($initialTareDocument->version, $tareDocuments->last()->version);
        $this->assertGreaterThan($initialGrossDocument->version, $grossDocuments->last()->version);
        foreach ([$initialTareDocument, $initialGrossDocument, $revisedTareDocument, $updatedGrossDocument] as $archivedDocument) {
            Storage::disk('transport_documents')->assertExists($archivedDocument->storage_path);
        }

        $latestGrossDocument = $grossDocuments->last();
        $pdfResponse = $this->actingAs($supervisor, 'web')
            ->get(route('weighing.result-document', [
                'transaction' => $transaction,
                'record' => $record,
                'snapshot' => 'gross',
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertSame(
            Storage::disk('transport_documents')->get($latestGrossDocument->storage_path),
            $pdfResponse->getContent(),
        );

        $audit = AuditLog::query()
            ->where('event', 'weighing.value_corrected')
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('gross', data_get($audit->properties, 'stage'));
        $this->assertSame('5200.000', data_get($audit->properties, 'new_value'));
        $this->assertSame(Role::Supervisor->value, data_get($audit->properties, 'role'));
        $this->assertNull($audit->reason);
    }

    public function test_operational_staff_can_see_weighing_results_and_evidence_from_transaction_detail(): void
    {
        Storage::fake('transport_documents');
        [$operator, $weigher, , $transaction] = $this->createWorkflowFixture();
        $workflow = app(TransportWorkflow::class);
        $this->markInTransitWithWaybill($workflow, $transaction, $operator);
        $workflow->sendToWeighing($transaction, $operator);
        $record = $this->recordWeighingPair($workflow, $transaction, $weigher, [
            'tare_weight' => '100.000',
            'gross_weight' => '500.000',
            'ticket_prefix' => 'TICKET-OPERATIONAL-VIEW',
        ]);
        Storage::disk('transport_documents')->put($record->tare_evidence_path, 'tare proof');
        Storage::disk('transport_documents')->put($record->gross_evidence_path, 'gross proof');

        $this->actingAs($operator, 'web')
            ->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('Riwayat penimbangan')
            ->assertSee('100')
            ->assertSee('500')
            ->assertSee('400')
            ->assertSee('Lihat bukti Tara awal')
            ->assertSee('Lihat bukti Bruto awal')
            ->assertDontSee('>v1<', false);

        $this->actingAs($operator, 'web')
            ->get(route('weighing.evidence', [
                'transaction' => $transaction,
                'record' => $record,
                'stage' => 'tare',
                'preview' => 1,
            ]))
            ->assertOk();
    }

    public function test_schedule_dates_cannot_be_in_the_past_in_jakarta_time_and_allow_today(): void
    {
        [$operator, , , $transaction] = $this->createWorkflowFixture();
        $today = now('Asia/Jakarta')->startOfDay();
        $payload = [
            'iml_number' => $transaction->iml_number,
            'vendor_id' => $transaction->vendor_id,
            'vehicle_id' => $transaction->vehicle_id,
            'driver_id' => $transaction->driver_id,
            'waste_type_id' => $transaction->waste_type_id,
            'origin_location_id' => $transaction->origin_location_id,
            'destination_location_id' => $transaction->destination_location_id,
            'destination_company_id' => $transaction->destination->company_id,
            'warehouse_id' => $transaction->warehouse_id,
            'document_tonnage' => $transaction->document_tonnage,
            'notes' => $transaction->notes,
        ];

        $this->actingAs($operator, 'web')
            ->get(route('transactions.create'))
            ->assertOk()
            ->assertSee('min="'.$today->format('Y-m-d').'T00:00"', false);

        $this->actingAs($operator, 'web')
            ->put(route('transactions.update', $transaction), [
                ...$payload,
                'scheduled_at' => $today->copy()->subDay()->setTime(8, 0)->format('Y-m-d\TH:i'),
                'schedule_change_reason' => 'Penyesuaian jadwal pengangkutan.',
            ])
            ->assertSessionHasErrors('scheduled_at');

        $this->actingAs($operator, 'web')
            ->put(route('transactions.update', $transaction), [
                ...$payload,
                'scheduled_at' => $today->copy()->setTime(12, 0)->format('Y-m-d\TH:i'),
                'schedule_change_reason' => 'Penyesuaian jadwal pengangkutan.',
            ])
            ->assertRedirect(route('transactions.show', $transaction));

        $this->assertSame(
            $today->copy()->setTime(12, 0)->utc()->format('Y-m-d H:i:s'),
            $transaction->fresh()->scheduled_at->format('Y-m-d H:i:s'),
        );
    }

    public function test_dashboard_displays_schedule_creation_time_in_jakarta_time(): void
    {
        [$operator, , , $transaction] = $this->createWorkflowFixture();
        $createdAt = $transaction->created_at
            ->timezone('Asia/Jakarta')
            ->locale('id')
            ->translatedFormat('j F Y, H:i').' WIB';

        $this->actingAs($operator, 'web')
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Dibuat')
            ->assertSee($createdAt);
    }

    public function test_weighing_dashboard_and_queue_show_status_filters_and_detail_only_actions(): void
    {
        [$operator, $weigher, , $transaction] = $this->createWorkflowFixture();
        $workflow = app(TransportWorkflow::class);
        $this->markInTransitWithWaybill($workflow, $transaction, $operator);
        $workflow->sendToWeighing($transaction, $operator);

        $this->actingAs($weigher, 'web')
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('PERLU DITINDAKLANJUTI')
            ->assertSee('Menunggu Tara')
            ->assertSee('Nomor IML')
            ->assertSee('Tindakan berikutnya');

        $this->actingAs($weigher, 'web')
            ->get(route('weighing.index', ['status' => 'waiting_tare', 'search' => $transaction->iml_number]))
            ->assertOk()
            ->assertSee('Menunggu Tara')
            ->assertSee('Detail')
            ->assertDontSee('Catat Tara');
    }

    public function test_schedule_changes_require_a_reason_are_audited_and_render_in_jakarta_time(): void
    {
        [, , $supervisor, $transaction] = $this->createWorkflowFixture();
        $earlySchedule = now('Asia/Jakarta')->addDays(2)->setTime(8, 0);
        $lateSchedule = now('Asia/Jakarta')->addDays(3)->setTime(11, 0);
        $payload = [
            'iml_number' => $transaction->iml_number,
            'vendor_id' => $transaction->vendor_id,
            'vehicle_id' => $transaction->vehicle_id,
            'driver_id' => $transaction->driver_id,
            'waste_type_id' => $transaction->waste_type_id,
            'origin_location_id' => $transaction->origin_location_id,
            'destination_location_id' => $transaction->destination_location_id,
            'warehouse_id' => $transaction->warehouse_id,
            'document_tonnage' => $transaction->document_tonnage,
            'notes' => $transaction->notes,
        ];

        $this->actingAs($supervisor, 'web')
            ->get(route('transactions.edit', $transaction))
            ->assertForbidden();

        $this->assertDatabaseMissing('audit_logs', [
            'subject_type' => $transaction->getMorphClass(),
            'subject_id' => $transaction->id,
            'event' => 'transport.updated',
        ]);

        $operator = User::findOrFail($transaction->created_by);
        $this->actingAs($operator, 'web')
            ->put(route('transactions.update', $transaction), [
                ...$payload,
                'scheduled_at' => $earlySchedule->format('Y-m-d\TH:i'),
            ])
            ->assertSessionHasErrors('schedule_change_reason');

        $this->actingAs($operator, 'web')
            ->put(route('transactions.update', $transaction), [
                ...$payload,
                'scheduled_at' => $earlySchedule->format('Y-m-d\TH:i'),
                'schedule_change_reason' => 'Vendor meminta datang lebih awal.',
            ])
            ->assertRedirect(route('transactions.show', $transaction));

        $this->assertSame($earlySchedule->utc()->format('Y-m-d H:i:s'), $transaction->fresh()->scheduled_at->format('Y-m-d H:i:s'));

        $this->actingAs($operator, 'web')
            ->put(route('transactions.update', $transaction), [
                ...$payload,
                'scheduled_at' => $lateSchedule->format('Y-m-d\TH:i'),
                'schedule_change_reason' => 'Ketersediaan kendaraan berubah.',
            ])
            ->assertRedirect(route('transactions.show', $transaction));

        $history = AuditLog::query()
            ->where('subject_type', $transaction->getMorphClass())
            ->where('subject_id', $transaction->id)
            ->where('event', 'transport.updated')
            ->latest('id')
            ->get();

        $this->assertCount(2, $history);
        $this->assertSame('Ketersediaan kendaraan berubah.', $history->first()->reason);
        $this->assertSame('Vendor meminta datang lebih awal.', $history->last()->reason);
        $this->assertSame($operator->id, $history->first()->user_id);

        $this->actingAs($supervisor, 'web')
            ->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('Perubahan waktu rencana')
            ->assertSee('Vendor meminta datang lebih awal.')
            ->assertSee('Ketersediaan kendaraan berubah.')
            ->assertSee('WIB')
            ->assertSee('11:00');
    }

    public function test_schedule_date_filters_use_jakarta_day_boundaries(): void
    {
        [$operator, , $supervisor, $transaction] = $this->createWorkflowFixture();
        $localStart = now('Asia/Jakarta')->addDays(2)->startOfDay()->addMinutes(30);
        $transaction->update(['scheduled_at' => $localStart->copy()->utc()]);

        $outsideTransaction = $transaction->replicate();
        $outsideTransaction->transaction_number = 'TRX-OUTSIDE-JAKARTA-DATE';
        $outsideTransaction->scheduled_at = $localStart->copy()->addDay()->utc();
        $outsideTransaction->save();
        $filters = [
            'from' => $localStart->format('Y-m-d'),
            'to' => $localStart->format('Y-m-d'),
        ];

        $this->actingAs($operator, 'web')
            ->get(route('transactions.index', $filters))
            ->assertOk()
            ->assertSee($transaction->transaction_number)
            ->assertDontSee($outsideTransaction->transaction_number);

        $this->actingAs($supervisor, 'web')
            ->get(route('reports.index', $filters))
            ->assertOk()
            ->assertSee($transaction->transaction_number)
            ->assertDontSee($outsideTransaction->transaction_number);
    }

    public function test_weighing_forms_use_server_times_and_create_separate_pdf_snapshots(): void
    {
        Storage::fake('transport_documents');
        [$operator, $weigher, $supervisor, $transaction] = $this->createWorkflowFixture();
        $workflow = app(TransportWorkflow::class);
        $this->markInTransitWithWaybill($workflow, $transaction, $operator);
        $workflow->sendToWeighing($transaction, $operator);
        $staleTareAt = now('Asia/Jakarta')->subDays(3);

        $this->actingAs($weigher, 'web')
            ->get(route('weighing.create', $transaction))
            ->assertOk()
            ->assertDontSee('name="evidence"', false)
            ->assertDontSee('name="tare_weighed_at"', false)
            ->assertDontSee('name="tare_ticket_reference"', false)
            ->assertDontSee('belum terhubung langsung ke alat timbang');

        $this->actingAs($weigher, 'web')
            ->post(route('weighing.store', $transaction), [
                'tare_weight' => '1000',
                'tare_weighed_at' => $staleTareAt->format('Y-m-d\TH:i:s'),
                'tare_ticket_reference' => 'TICKET-TIMEZONE-TARA',
            ])
            ->assertRedirect(route('transactions.show', $transaction));

        $record = $transaction->fresh()->currentWeighing;
        $this->assertSame('1000.000', $record->tare_weight);
        $this->assertDatabaseHas('weighing_records', [
            'id' => $record->id,
            'tare_weight' => '1000.000',
        ]);
        $this->assertNotNull($record->tare_weighed_at);
        $this->assertNotSame($staleTareAt->utc()->format('Y-m-d H:i:s'), $record->tare_weighed_at->format('Y-m-d H:i:s'));
        $tareAt = $record->tare_weighed_at;
        $this->actingAs($weigher, 'web')
            ->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('Tara tersimpan')
            ->assertSee('Lihat Tara')
            ->assertSee('1.000')
            ->assertDontSee('1.000,000');
        $tareDocumentPath = $record->tare_evidence_path;
        Storage::disk('transport_documents')->assertExists($tareDocumentPath);
        $tareMetadata = json_decode(Storage::disk('transport_documents')->get($tareDocumentPath.'.metadata.json'), true);
        $this->assertSame('tare', $tareMetadata['snapshot']);
        $this->assertSame('WBT-'.$transaction->transaction_number.'-v1-tare', $tareMetadata['document_version']);
        $this->assertSame(0, $record->evidenceVersions()->count());
        $this->actingAs($weigher, 'web')
            ->get(route('weighing.result-document', [$transaction, $record, 'snapshot' => 'tare']))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertSee('%PDF', false);

        $this->actingAs($weigher, 'web')
            ->patch(route('weighing.verify-tare', [$transaction, $record]))
            ->assertRedirect();
        $workflow->markLoadingComplete($transaction->fresh(), $operator);
        $staleGrossAt = now('Asia/Jakarta')->subDays(2);

        $this->actingAs($weigher, 'web')
            ->post(route('weighing.store', $transaction), [
                'gross_weight' => '5000',
                'gross_weighed_at' => $staleGrossAt->format('Y-m-d\TH:i:s'),
                'gross_ticket_reference' => 'TICKET-TIMEZONE-BRUTO',
            ])
            ->assertRedirect(route('transactions.show', $transaction));

        $record = $transaction->fresh()->currentWeighing;
        $this->assertSame($tareAt->utc()->format('Y-m-d H:i:s'), $record->tare_weighed_at->format('Y-m-d H:i:s'));
        $this->assertNotSame($staleGrossAt->utc()->format('Y-m-d H:i:s'), $record->gross_weighed_at->format('Y-m-d H:i:s'));
        $this->assertNull($record->gross_ticket_reference);
        $this->assertSame('5000.000', $record->gross_weight);
        $this->assertSame('4000.000', $record->net_weight);
        $this->assertDatabaseHas('weighing_records', [
            'id' => $record->id,
            'tare_weight' => '1000.000',
            'gross_weight' => '5000.000',
            'net_weight' => '4000.000',
        ]);
        $this->actingAs($weigher, 'web')
            ->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('1.000')
            ->assertSee('5.000')
            ->assertSee('4.000')
            ->assertDontSee('1.000,000')
            ->assertDontSee('5.000,000')
            ->assertDontSee('4.000,000');
        $grossDocumentPath = $record->gross_evidence_path;
        $this->assertStringStartsWith('generated-weighing/', $record->tare_evidence_path);
        $this->assertStringStartsWith('generated-weighing/', $grossDocumentPath);
        $this->assertNotSame($tareDocumentPath, $grossDocumentPath);
        $this->assertSame(0, $record->evidenceVersions()->count());
        Storage::disk('transport_documents')->assertExists($record->tare_evidence_path);
        Storage::disk('transport_documents')->assertExists($grossDocumentPath);
        $grossMetadata = json_decode(Storage::disk('transport_documents')->get($grossDocumentPath.'.metadata.json'), true);
        $this->assertSame('gross', $grossMetadata['snapshot']);
        $this->assertSame('4000.000', $record->net_weight);
        $this->actingAs($weigher, 'web')
            ->patch(route('weighing.verify-gross', [$transaction, $record]))
            ->assertRedirect();

        $tareDocumentResponse = $this->actingAs($weigher, 'web')
            ->get(route('weighing.result-document', [
                $transaction,
                $record,
                'snapshot' => 'tare',
                'download' => 1,
            ]));

        $tareDocumentResponse
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader(
                'content-disposition',
                'attachment; filename="hasil-timbang-'.$transaction->transaction_number.'-v1-tare.pdf"',
            );

        $downloadedPdf = $tareDocumentResponse->getContent();
        $this->assertIsString($downloadedPdf);
        $this->assertStringStartsWith('%PDF-', $downloadedPdf);
        $this->assertStringEndsWith('%%EOF', trim($downloadedPdf));

        $archivedTareDocument = WeighingResultDocument::query()
            ->where('transport_transaction_id', $transaction->id)
            ->where('weighing_record_id', $record->id)
            ->where('snapshot', 'tare')
            ->latest('version')
            ->firstOrFail();
        $this->assertSame('tare', $archivedTareDocument->stage);
        $this->assertGreaterThanOrEqual(1, $archivedTareDocument->version);
        Storage::disk('transport_documents')->assertExists($tareDocumentPath);
        Storage::disk('transport_documents')->assertExists($archivedTareDocument->storage_path);
        $this->assertSame(
            hash(
                'sha256',
                Storage::disk('transport_documents')->get($archivedTareDocument->storage_path),
            ),
            $archivedTareDocument->pdf_sha256,
        );

        $tarePdfMetadata = json_decode(
            Storage::disk('transport_documents')->get($archivedTareDocument->storage_path.'.metadata.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $this->assertSame('tare', $tarePdfMetadata['snapshot']);
        $this->assertSame((string) $transaction->id, $tarePdfMetadata['transaction_id']);
        $this->assertSame((string) $record->id, $tarePdfMetadata['weighing_record_id']);
        $this->assertSame($archivedTareDocument->fingerprint, $tarePdfMetadata['fingerprint']);

        $tareSnapshotHtml = view('workspace.documents.weighing-result', [
            'transaction' => $transaction->fresh(),
            'record' => $record->fresh(['tareWeigher', 'grossWeigher', 'weigher']),
            'approval' => null,
            'correction' => null,
            'stage' => 'tare',
            'document_version' => 'WBT-'.$transaction->transaction_number.'-v1-tare',
            'recorded_at' => $record->tare_weighed_at,
            'generated_at' => now(),
            'is_tare_snapshot' => true,
            'transport_snapshot' => app(TransportSnapshotService::class)->resolve($transaction->fresh()),
            'verification_status' => 'Tara terverifikasi Petugas Timbang',
            'verificationStatus' => 'Tara terverifikasi Petugas Timbang',
        ])->render();
        $this->assertStringContainsString($transaction->iml_number, $tareSnapshotHtml);
        $this->assertStringContainsString('<th>Tara (Kg)</th><td>1.000</td>', $tareSnapshotHtml);
        $this->assertStringContainsString('Tara terverifikasi Petugas Timbang', $tareSnapshotHtml);
        $this->assertStringNotContainsString('<th>Bruto (Kg)</th>', $tareSnapshotHtml);
        $this->assertSame('1000.000', $record->fresh()->tare_weight);
        $this->assertSame($tareAt->utc()->format('Y-m-d H:i:s'), $record->fresh()->tare_weighed_at->format('Y-m-d H:i:s'));

        $grossSnapshotHtml = view('workspace.documents.weighing-result', [
            'transaction' => $transaction->fresh(),
            'record' => $record->fresh(['tareWeigher', 'grossWeigher', 'weigher']),
            'approval' => null,
            'correction' => null,
            'stage' => 'gross',
            'document_version' => 'WBT-'.$transaction->transaction_number.'-v1-gross',
            'recorded_at' => $record->gross_weighed_at,
            'generated_at' => now(),
            'is_tare_snapshot' => false,
            'transport_snapshot' => app(TransportSnapshotService::class)->resolve($transaction->fresh()),
            'verification_status' => 'Bruto dan Netto terverifikasi Petugas Timbang',
            'verificationStatus' => 'Bruto dan Netto terverifikasi Petugas Timbang',
        ])->render();
        $this->assertStringContainsString('<th>Bruto (Kg)</th><td>5.000</td>', $grossSnapshotHtml);
        $this->assertStringContainsString($transaction->iml_number, $grossSnapshotHtml);

        $this->actingAs($supervisor, 'web')
            ->post(route('supervisor.approvals.decide', $transaction), ['decision' => 'approved'])
            ->assertRedirect(route('supervisor.approvals.index'));

        $approval = $transaction->approvals()->latest('id')->firstOrFail();
        $approvalLog = AuditLog::query()
            ->where('event', 'weighing.result_document_generated')
            ->where('subject_type', $record->getMorphClass())
            ->where('subject_id', $record->id)
            ->get()
            ->first(fn (AuditLog $log): bool => data_get($log->properties, 'snapshot') === 'approval-'.$approval->id);
        $this->assertNotNull($approvalLog);
        $approvalDocumentPath = data_get($approvalLog->properties, 'path');
        Storage::disk('transport_documents')->assertExists($approvalDocumentPath);
        $approvalMetadata = json_decode(Storage::disk('transport_documents')->get($approvalDocumentPath.'.metadata.json'), true);
        $this->assertSame('Disetujui Supervisor', $approvalMetadata['verification_status']);
        Storage::disk('transport_documents')->assertExists($tareDocumentPath);

        $this->actingAs($weigher, 'web')
            ->post(route('weighing.correction.request', [$transaction, $record]), [
                'reason' => 'Koreksi hasil timbang untuk verifikasi ulang.',
            ])
            ->assertRedirect();
        $correction = $transaction->correctionRequests()->latest('id')->firstOrFail();

        $this->actingAs($supervisor, 'web')
            ->patch(route('supervisor.corrections.decide', $correction), [
                'decision' => 'approved',
                'note' => 'Penimbangan ulang disetujui.',
            ])
            ->assertRedirect(route('supervisor.approvals.index'));

        Storage::disk('transport_documents')->assertExists($tareDocumentPath);
        $correctionLog = AuditLog::query()
            ->where('event', 'weighing.result_document_generated')
            ->where('subject_type', $record->getMorphClass())
            ->where('subject_id', $record->id)
            ->get()
            ->first(fn (AuditLog $log): bool => data_get($log->properties, 'snapshot') === 'correction-'.$correction->id);
        $this->assertNotNull($correctionLog);
        $correctionDocumentPath = data_get($correctionLog->properties, 'path');
        Storage::disk('transport_documents')->assertExists($correctionDocumentPath);
        $correctionMetadata = json_decode(Storage::disk('transport_documents')->get($correctionDocumentPath.'.metadata.json'), true);
        $this->assertSame('Koreksi disetujui Supervisor — penimbangan ulang menunggu', $correctionMetadata['verification_status']);
        Storage::disk('transport_documents')->assertExists($tareDocumentPath);
        Storage::disk('transport_documents')->assertExists($grossDocumentPath);
    }

    public function test_weighing_api_persists_and_returns_kilogram_values_without_rescaling(): void
    {
        Storage::fake('transport_documents');
        [$operator, $weigher, , $transaction] = $this->createWorkflowFixture();
        $workflow = app(TransportWorkflow::class);
        $this->markInTransitWithWaybill($workflow, $transaction, $operator);
        $workflow->sendToWeighing($transaction, $operator);
        $this->postJson(route('api.v1.transactions.weighings.tare', $transaction), [
            'tare_weight' => '1000',
        ])->assertUnauthorized();
        Auth::forgetGuards();
        $this->assertTrue($weigher->hasPermission('weighing.record'));
        $token = $weigher->createToken('weight-units-test')->plainTextToken;

        $tareResponse = $this->withToken($token)
            ->postJson(route('api.v1.transactions.weighings.tare', $transaction), [
                'tare_weight' => '1000',
            ]);
        $this->assertSame(201, $tareResponse->status(), $tareResponse->getContent());
        $tareResponse->assertJsonPath('data.weighing.tare_weight', '1000.000');
        $record = $transaction->fresh()->currentWeighing;
        $this->assertSame('1000.000', $record->tare_weight);
        $this->assertDatabaseHas('weighing_records', [
            'id' => $record->id,
            'tare_weight' => '1000.000',
        ]);

        $workflow->verifyTare($transaction->fresh(), $record, $weigher);
        $workflow->markLoadingComplete($transaction->fresh(), $operator);
        Auth::forgetGuards();

        $grossResponse = $this->withToken($token)
            ->postJson(route('api.v1.transactions.weighings.gross', $transaction), [
                'gross_weight' => '5000',
            ]);
        $this->assertSame(201, $grossResponse->status(), $grossResponse->getContent());
        $grossResponse
            ->assertJsonPath('data.weighing.gross_weight', '5000.000')
            ->assertJsonPath('data.weighing.net_weight', '4000.000');

        $this->assertSame('1000.000', $record->fresh()->tare_weight);
        $this->assertSame('5000.000', $record->fresh()->gross_weight);
        $this->assertSame('4000.000', $record->fresh()->net_weight);
        $this->assertDatabaseHas('weighing_records', [
            'id' => $record->id,
            'tare_weight' => '1000.000',
            'gross_weight' => '5000.000',
            'net_weight' => '4000.000',
        ]);
        $this->assertSame($record->id, $grossResponse->json('data.weighing.id'));
        $this->assertSame('1000.000', $tareResponse->json('data.weighing.tare_weight'));

        Auth::forgetGuards();
        $this->withToken($token)
            ->getJson(route('api.v1.transactions.show', $transaction))
            ->assertOk()
            ->assertJsonPath('data.transaction.weighings.0.tare_weight', '1000.000')
            ->assertJsonPath('data.transaction.weighings.0.gross_weight', '5000.000')
            ->assertJsonPath('data.transaction.weighings.0.net_weight', '4000.000');
    }

    /**
     * @return array{User, User, User, TransportTransaction}
     */
    public function test_vendor_invoice_is_prepared_automatically_from_verified_weight_and_active_tariff(): void
    {
        [$operator, $weigher, $supervisor, $transaction] = $this->createWorkflowFixture();
        $vendor = $transaction->vendor;

        VendorRate::create([
            'vendor_id' => $vendor->id,
            'waste_type_id' => $transaction->waste_type_id,
            'rate' => '1000.00',
            'effective_from' => now('Asia/Jakarta')->toDateString(),
            'effective_to' => null,
            'is_active' => true,
        ]);

        $workflow = app(TransportWorkflow::class);
        $this->markInTransitWithWaybill($workflow, $transaction, $operator, true);
        $waybill = $transaction->latestDocuments()
            ->whereRaw('LOWER(TRIM(document_type)) = ?', ['surat jalan'])
            ->firstOrFail();
        $waybill->update([
            'verification_status' => 'verified',
            'verified_by' => $operator->id,
            'verified_at' => now(),
        ]);

        $workflow->sendToWeighing($transaction, $operator);
        $this->recordWeighingPair($workflow, $transaction, $weigher, [
            'tare_weight' => '100.000',
            'gross_weight' => '500.000',
            'ticket_prefix' => 'TICKET-AUTO-INVOICE',
        ]);

        $this->assertSame(0, $transaction->fresh()->vendorInvoices()->count());
        $workflow->decideApproval(
            $transaction->fresh(),
            ApprovalDecision::Approved,
            null,
            $supervisor,
        );

        $invoice = $transaction->fresh()->vendorInvoices()->first();

        $this->assertNotNull($invoice);
        $this->assertSame('automatic', $invoice->source);
        $this->assertSame('pending', $invoice->vendor_confirmation_status);
        $this->assertSame('400000.00', (string) $invoice->total_amount);
        $this->assertSame(1, $invoice->transactions()->count());

        $line = DB::table('vendor_invoice_transactions')
            ->where('vendor_invoice_id', $invoice->id)
            ->where('transport_transaction_id', $transaction->id)
            ->first();

        $this->assertSame(1000.0, (float) $line->tariff_rate);
        $this->assertSame(400.0, (float) $line->net_weight);
        $this->assertSame(400000.0, (float) $line->billed_amount);
    }

    public function test_xendit_webhook_duplicate_status_is_not_applied_twice(): void
    {
        Storage::fake('transport_documents');
        config([
            'services.xendit.webhook_token' => 'test-webhook-token',
        ]);

        [$operator, , , $transaction] = $this->createWorkflowFixture();
        $invoice = VendorInvoice::create([
            'vendor_id' => $transaction->vendor_id,
            'invoice_number' => 'INV-DUPLICATE-TEST',
            'invoice_date' => today()->toDateString(),
            'total_amount' => '100000.00',
            'status' => 'awaiting_payment',
            'recorded_by' => $operator->id,
        ]);
        $bankAccount = VendorBankAccount::create([
            'vendor_id' => $transaction->vendor_id,
            'account_holder_name' => 'Vendor Uji',
            'account_number' => '1234567890',
            'bank_code' => 'CENAIDJA',
            'is_active' => true,
        ]);
        $payment = VendorInvoicePayment::create([
            'vendor_invoice_id' => $invoice->id,
            'vendor_bank_account_id' => $bankAccount->id,
            'amount' => '100000.00',
            'status' => 'processing',
            'payment_reference' => 'WST-DUPLICATE-TEST',
            'payment_provider' => 'xendit',
            'provider_reference' => 'payout-duplicate-test',
            'provider_status' => 'ACCEPTED',
            'approval_status' => 'approved',
            'recorded_by' => $operator->id,
        ]);

        $payload = [
            'event' => 'payout.updated',
            'data' => [
                'payout_id' => 'payout-duplicate-test',
                'reference_id' => 'WST-DUPLICATE-TEST',
                'status' => 'SUCCEEDED',
            ],
        ];

        $this->postJson(route('webhooks.xendit.payouts'), $payload, [
            'x-callback-token' => 'test-webhook-token',
        ])
            ->assertOk();
        $this->postJson(route('webhooks.xendit.payouts'), $payload, [
            'x-callback-token' => 'test-webhook-token',
        ])
            ->assertOk();

        $payment->refresh();
        $this->assertSame('paid', $payment->status);
        $this->assertSame('SUCCEEDED', $payment->provider_status);
        $this->assertSame(1, AuditLog::where('subject_type', $payment->getMorphClass())
            ->where('subject_id', $payment->id)
            ->where('event', 'vendor_invoice.xendit_payout_status_updated')
            ->count());
    }

    private function createWorkflowFixture(string $plateNumber = 'TEST-001', string $imlNumber = '44189761'): array
    {
        $operator = User::factory()->create(['role' => Role::Operational, 'is_active' => true]);
        $weigher = User::factory()->create(['role' => Role::Weighing, 'is_active' => true]);
        $supervisor = User::factory()->create(['role' => Role::Supervisor, 'is_active' => true]);
        $vendor = Vendor::create(['name' => 'Vendor Uji', 'is_active' => true]);
        $company = Company::create(['name' => 'PT Indah Kiat Karawang', 'is_active' => true]);
        $receiverCompany = Company::create(['name' => 'PT Penerima Uji', 'is_active' => true]);
        $vehicle = Vehicle::create([
            'vendor_id' => $vendor->id,
            'plate_number' => $plateNumber,
            'is_active' => true,
        ]);
        $driver = Driver::create([
            'vendor_id' => $vendor->id,
            'name' => 'Sopir Uji',
            'phone' => '08123456789',
            'is_active' => true,
        ]);
        $warehouse = Warehouse::create([
            'company_id' => $company->id,
            'name' => 'Gudang Uji',
            'address' => 'Alamat Gudang Uji',
            'is_active' => true,
        ]);
        $wasteType = WasteType::create([
            'name' => $plateNumber === 'TEST-001' ? 'Jenis Uji' : 'Jenis Uji '.$plateNumber,
            'code' => $plateNumber === 'TEST-001' ? 'TEST' : 'TEST-'.$plateNumber,
            'category' => 'B3',
            'is_active' => true,
        ]);
        $origin = Location::create([
            'company_id' => $company->id,
            'warehouse_id' => $warehouse->id,
            'name' => 'Lokasi Asal Uji',
            'address' => 'Alamat Asal Uji',
            'location_type' => 'asal',
            'is_active' => true,
        ]);
        $destination = Location::create([
            'company_id' => $receiverCompany->id,
            'name' => 'Lokasi Tujuan Uji',
            'address' => 'Alamat Tujuan Uji',
            'location_type' => 'tujuan',
            'is_active' => true,
        ]);
        $transaction = app(TransportWorkflow::class)->createTransaction([
            'scheduled_at' => now()->addHour(),
            'iml_number' => $imlNumber,
            'vendor_id' => $vendor->id,
            'vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'waste_type_id' => $wasteType->id,
            'origin_location_id' => $origin->id,
            'destination_location_id' => $destination->id,
            'warehouse_id' => $warehouse->id,
            'document_tonnage' => '900.000',
            'notes' => null,
        ], $operator);

        return [$operator, $weigher, $supervisor, $transaction];
    }

    private function markInTransitWithWaybill(
        TransportWorkflow $workflow,
        TransportTransaction $transaction,
        User $actor,
        bool $keepActiveWaybill = false,
    ): void {
        $waybill = $transaction->documents()->create([
            'document_type' => 'Surat Jalan',
            'original_name' => 'surat-jalan.pdf',
            'storage_path' => $transaction->id.'/surat-jalan.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 100,
            'uploaded_by' => $actor->id,
            'verification_status' => 'pending',
        ]);

        $workflow->markInTransit($transaction->fresh(), $actor);

        if (! $keepActiveWaybill) {
            $waybill->update([
                'verification_status' => 'verified',
                'verified_by' => $actor->id,
                'verified_at' => now(),
                'archived_at' => now(),
                'archived_by' => $actor->id,
            ]);
        }
    }

    /**
     * @param  array{tare_weight: string, gross_weight: string, ticket_prefix: string}  $weights
     */
    private function recordWeighingPair(
        TransportWorkflow $workflow,
        TransportTransaction $transaction,
        User $weigher,
        array $weights,
    ): WeighingRecord {
        $tareAt = now()->subMinutes(2);

        $record = $workflow->recordTare($transaction, [
            'tare_weight' => $weights['tare_weight'],
            'tare_weighed_at' => $tareAt,
            'tare_ticket_reference' => $weights['ticket_prefix'].'-TARA',
            'evidence_path' => $transaction->id.'/tare-'.$weights['ticket_prefix'].'.pdf',
        ], $weigher);

        $workflow->verifyTare($transaction->fresh(), $record, $weigher);
        $workflow->markLoadingComplete($transaction->fresh(), User::findOrFail($transaction->created_by));

        $record = $workflow->recordGross($transaction->fresh(), [
            'gross_weight' => $weights['gross_weight'],
            'gross_weighed_at' => now()->subMinute(),
            'gross_ticket_reference' => $weights['ticket_prefix'].'-BRUTO',
            'evidence_path' => $transaction->id.'/gross-'.$weights['ticket_prefix'].'.pdf',
        ], $weigher);
        $workflow->verifyGross($transaction->fresh(), $record, $weigher);

        return $record->fresh();
    }
}
