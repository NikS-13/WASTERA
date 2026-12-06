<?php

namespace App\Services;

use App\Enums\ApprovalDecision;
use App\Enums\Role;
use App\Enums\TransactionStatus;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\TransportDocument;
use App\Models\TransportTransaction;
use App\Models\WeighingCorrectionRequest;
use App\Support\WeightFormatter;
use Illuminate\Support\Carbon;

class TransportProgressTimeline
{
    public function __construct(private readonly GeneratedTransportDocumentService $generatedDocuments) {}

    /**
     * @return list<array{
     *     number:int,
     *     title:string,
     *     description:string,
     *     status:string,
     *     occurred_at:?Carbon,
     *     actor:?string,
     *     details:list<string>,
     *     action_url:?string,
     *     action_label:?string
     * }>
     */
    public function for(TransportTransaction $transaction): array
    {
        $status = $transaction->status;
        $events = AuditLog::query()
            ->with('user')
            ->where('subject_type', $transaction->getMorphClass())
            ->where('subject_id', $transaction->getKey())
            ->get()
            ->keyBy('event');
        $documents = $transaction->latestDocuments()->with('uploader')->get();
        $waybills = $documents->filter(fn (TransportDocument $document): bool => mb_strtolower(trim($document->document_type)) === 'surat jalan');
        $waybill = $waybills->sortByDesc('id')->first();
        $generatedImlAvailable = $this->generatedDocuments->exists($transaction, 'iml');
        $generatedWaybillAvailable = $this->generatedDocuments->exists($transaction, 'surat-jalan');
        $hasValidImlNumber = is_string($transaction->iml_number)
            && preg_match('/\A[0-9]{8}\z/', $transaction->iml_number) === 1;
        $imlIssued = $hasValidImlNumber && $transaction->iml_recorded_at !== null;
        $imlStatus = $imlIssued
            ? ($generatedImlAvailable ? 'completed' : 'issue')
            : ($transaction->iml_number !== null || $transaction->iml_recorded_at !== null ? 'issue' : 'waiting');
        $supplementaryDocumentCount = $documents->count() - $waybills->count();
        $weighing = $transaction->currentWeighing;
        $tareRecorded = $weighing?->tare_weight !== null && $weighing->tare_weighed_at !== null;
        $tareVerified = $weighing?->tare_verified_at !== null;
        $grossRecorded = $weighing?->gross_weight !== null
            && $weighing->net_weight !== null
            && $weighing->gross_weighed_at !== null;
        $grossVerified = $weighing?->gross_verified_at !== null;
        $tareVerifierRole = $weighing?->tareVerifier?->role?->label() ?? Role::Weighing->label();
        $grossVerifierRole = $weighing?->grossVerifier?->role?->label() ?? Role::Weighing->label();
        $latestApproval = $transaction->approvals()->with('approver')->latest('id')->first();
        $approvedCurrentWeighing = $status === TransactionStatus::Approved
            && $weighing !== null
            && $latestApproval?->decision === ApprovalDecision::Approved
            && (int) $latestApproval->weighing_record_id === (int) $weighing->getKey();
        $supervisorCorrectionPending = $status === TransactionStatus::ReverificationRequired;
        $tareStageComplete = $tareVerified || $approvedCurrentWeighing || ($supervisorCorrectionPending && $tareRecorded);
        $grossStageComplete = $grossVerified || $approvedCurrentWeighing || ($supervisorCorrectionPending && $grossRecorded);
        $invoice = $transaction->vendorInvoices->sortByDesc('created_at')->first();
        $legacyInvoice = $transaction->invoices->sortByDesc('created_at')->first();
        $invoiceRecordedAt = $invoice?->created_at ?? $legacyInvoice?->created_at;
        $invoiceRecorder = $invoice?->recorder ?? $legacyInvoice?->recorder;
        $invoiceDetails = $invoice
            ? 'Invoice tercatat · '.($invoice->invoice_number ?: 'nomor tidak tersedia').' · '.$invoice->display_status.' · '.$invoice->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB'
            : ($legacyInvoice
                ? 'Biaya/invoice lama tercatat'.($legacyInvoice->invoice_number ? ' · '.$legacyInvoice->invoice_number : '').' · '.$legacyInvoice->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB'
                : 'Invoice belum dicatat · catat setelah vendor mengirim invoice atau surat tagihan (tidak menghalangi penyelesaian pengangkutan)');
        $inTransitEvent = $events->get('transport.marked_in_transit');
        $createdEvent = $events->get('transport.created');
        $monitoringEvent = $events->get('transport.submitted_for_monitoring');
        $completionEvent = $events->get('transport.completed');
        $generatedImlAt = $this->generatedDocuments->generatedAt($transaction, 'iml');
        $generatedWaybillAt = $this->generatedDocuments->generatedAt($transaction, 'surat-jalan');
        $latestWeighingCorrection = $supervisorCorrectionPending && $weighing !== null
            ? AuditLog::query()
                ->with('user')
                ->where('subject_type', $weighing->getMorphClass())
                ->where('subject_id', $weighing->getKey())
                ->where('event', 'weighing.value_corrected')
                ->latest('id')
                ->first()
            : null;
        $latestCorrection = $transaction->correctionRequests()
            ->with(['requester', 'decider'])
            ->latest('id')
            ->first();
        $latestCorrectionAt = $latestCorrection?->decided_at ?? $latestCorrection?->created_at;
        $correctionIsLatest = $latestCorrection !== null
            && ($latestApproval === null
                || ($latestCorrectionAt !== null
                    && $latestApproval->created_at !== null
                    && $latestCorrectionAt->greaterThan($latestApproval->created_at)));
        $supervisorEventAt = null;
        $supervisorActor = null;
        $supervisorStatus = 'waiting';
        $supervisorDetails = [
            'Persetujuan Supervisor wajib sebelum hasil digunakan sebagai tonase final.',
            'Rekapitulasi tonase dan invoice hanya menggunakan hasil yang disetujui.',
        ];

        if ($correctionIsLatest && $latestCorrection instanceof WeighingCorrectionRequest) {
            $supervisorEventAt = $latestCorrectionAt;
            $supervisorActor = $latestCorrection->decider?->name ?? $latestCorrection->requester?->name;
            $supervisorStatus = match ($latestCorrection->status) {
                'approved' => 'completed',
                'rejected' => 'issue',
                default => 'active',
            };
            $supervisorDetails = [
                'Permintaan koreksi: '.$latestCorrection->request_reason,
                match ($latestCorrection->status) {
                    'approved' => 'Koreksi disetujui Supervisor; penimbangan ulang mengikuti alur yang tersedia.',
                    'rejected' => 'Permintaan koreksi ditolak Supervisor.',
                    default => 'Permintaan koreksi menunggu keputusan Supervisor.',
                },
            ];
        } elseif (! in_array($status, [TransactionStatus::AwaitingApproval, TransactionStatus::ReverificationRequired], true)
            && $latestApproval instanceof Approval) {
            $supervisorEventAt = $latestApproval->created_at;
            $supervisorActor = $latestApproval->approver?->name;
            $supervisorStatus = match ($latestApproval->decision) {
                ApprovalDecision::Approved => 'completed',
                ApprovalDecision::Rejected, ApprovalDecision::RevisionRequired => 'issue',
            };
            $supervisorDetails = [
                'Keputusan Supervisor: '.$latestApproval->decision->label(),
                ...($latestApproval->note ? ['Catatan Supervisor: '.$latestApproval->note] : []),
                'Keputusan dan aktor tersimpan pada riwayat persetujuan.',
            ];
        } elseif (in_array($status, [TransactionStatus::AwaitingApproval, TransactionStatus::ReverificationRequired], true)) {
            $supervisorEventAt = $supervisorCorrectionPending
                ? ($latestWeighingCorrection?->created_at ?? $weighing?->updated_at)
                : ($monitoringEvent?->created_at ?? $weighing?->gross_weighed_at);
            $supervisorActor = $supervisorCorrectionPending
                ? ($latestWeighingCorrection?->user?->name ?? 'Supervisor')
                : ($monitoringEvent?->user?->name ?? $weighing?->grossWeigher?->name);
            $supervisorStatus = 'active';
            $supervisorDetails = [
                $supervisorCorrectionPending
                    ? 'Nilai timbang terbaru menunggu persetujuan Supervisor; tahap penimbangan tidak diulang.'
                    : 'Hasil timbang menunggu keputusan Supervisor.',
                $supervisorCorrectionPending
                    ? 'Periksa nilai Tara, Bruto, dan Netto terbaru sebelum memberikan persetujuan akhir.'
                    : 'Dilakukan oleh: Supervisor sesuai hak akses persetujuan.',
            ];
        } elseif ($status === TransactionStatus::SupervisorRejected) {
            $supervisorStatus = 'issue';
            $supervisorDetails = ['Supervisor mengembalikan hasil kepada Petugas Timbang untuk diperbaiki.'];
        }
        $cancelled = in_array($status, [TransactionStatus::Cancelled, TransactionStatus::Rejected], true);

        return [
            $this->stage(
                1,
                'Jadwal pengangkutan dibuat',
                'Petugas Operasional menyimpan jadwal dan identitas transaksi.',
                'completed',
                $createdEvent?->created_at ?? $transaction->created_at,
                $createdEvent?->user?->name ?? $transaction->creator?->name,
                [
                    'Nomor transaksi: '.$transaction->transaction_number,
                    'Tanggal jadwal: '.$transaction->scheduled_at->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB.',
                    'Data jadwal disimpan sebagai snapshot untuk dokumen transaksi.',
                ],
            ),
            $this->stage(
                2,
                'Dokumen IML tersedia',
                'Nomor IML resmi dicatat dan dokumen dibuat otomatis berdasarkan jadwal.',
                $imlStatus,
                $transaction->iml_recorded_at,
                $transaction->imlRecorder?->name,
                [
                    $hasValidImlNumber
                        ? 'Nomor IML resmi: '.$transaction->iml_number
                        : ($transaction->iml_number ? 'Nomor IML tidak valid; harus tepat 8 digit angka.' : 'Nomor IML belum diterbitkan.'),
                    $imlIssued && $generatedImlAvailable
                        ? 'PDF IML tersedia dan dapat dibuka.'
                        : ($imlIssued
                            ? 'PDF IML belum tersedia; gunakan tindakan pembuatan ulang pada bagian dokumen.'
                            : 'PDF IML belum dapat diverifikasi karena nomor resmi belum diterbitkan.'),
                    $generatedImlAt
                        ? 'PDF IML dibuat '.$generatedImlAt->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB.'
                        : 'PDF IML belum berhasil dibuat.',
                ],
                $imlIssued && $generatedImlAvailable
                    ? route('transactions.documents.generated', [$transaction, 'iml'], false)
                    : null,
                $imlIssued && $generatedImlAvailable ? 'Buka PDF IML' : null,
            ),
            $this->stage(
                3,
                'PDF Surat Jalan dibuat',
                'Surat Jalan dibuat otomatis oleh sistem saat jadwal pengangkutan disimpan.',
                $generatedWaybillAvailable ? 'completed' : 'issue',
                $generatedWaybillAt ?? $waybill?->created_at,
                $generatedWaybillAvailable ? 'Sistem WASTERA' : $waybill?->uploader?->name,
                [
                    $generatedWaybillAvailable
                        ? 'PDF Surat Jalan sistem tersedia dan dibuat '.($generatedWaybillAt
                            ? $generatedWaybillAt->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB'
                            : 'pada waktu yang tercatat dalam metadata dokumen').'.'
                        : ($waybill ? 'Dokumen Surat Jalan lama tersedia · '.$waybill->original_name : 'PDF Surat Jalan gagal dibuat atau belum tersedia.'),
                    'PDF dapat dibuat ulang tanpa membuat dokumen duplikat.',
                ],
                $generatedWaybillAvailable
                    ? route('transactions.documents.generated', [$transaction, 'surat-jalan'], false)
                    : null,
                $generatedWaybillAvailable ? 'Buka PDF Surat Jalan' : null,
            ),
            $this->stage(
                4,
                'Kendaraan dalam perjalanan',
                'Petugas Operasional mencatat kendaraan mulai berjalan dan merekam kedatangan saat kendaraan tiba untuk penimbangan.',
                $transaction->arrived_at ? 'completed' : ($inTransitEvent ? ($status === TransactionStatus::InTransit ? 'active' : 'waiting') : ($status === TransactionStatus::Scheduled ? 'pending' : 'waiting')),
                $transaction->arrived_at ?? $inTransitEvent?->created_at,
                $transaction->arrivalRecorder?->name ?? $inTransitEvent?->user?->name,
                [
                    $inTransitEvent ? 'Dalam perjalanan sejak '.$inTransitEvent->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB' : 'Kendaraan belum ditandai dalam perjalanan.',
                    $transaction->arrived_at
                        ? 'Kedatangan: '.$transaction->arrived_at->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB · dicatat oleh '.($transaction->arrivalRecorder?->name ?? 'pengguna yang tidak lagi tersedia')
                            .' · '.($transaction->arrival_delay_minutes > 0
                                ? 'terlambat '.$transaction->arrival_delay_minutes.' menit'
                                : 'tepat waktu atau lebih awal')
                        : 'Kedatangan aktual belum dicatat.',
                    'Dilakukan oleh: Petugas Operasional.',
                    'Urutan: tandai dalam perjalanan, catat kedatangan aktual, lalu kirim transaksi ke penimbangan.',
                    'Status transaksi: '.$status->label(),
                ],
            ),
            $this->stage(
                5,
                'Penimbangan Tara',
                'Berat kendaraan kosong dicatat; PDF Timbang 1 dibuat otomatis dan status verifikasinya mengikuti nilai terbaru.',
                $tareStageComplete ? 'completed' : (in_array($status, [TransactionStatus::AwaitingWeighing, TransactionStatus::AwaitingTareVerification], true) ? 'active' : ($weighing?->tare_weight !== null ? 'waiting' : 'pending')),
                $weighing?->tare_weighed_at,
                $weighing?->tareWeigher?->name ?? $weighing?->weigher?->name,
                [
                    $weighing?->tare_weight !== null
                        ? 'Tara: '.WeightFormatter::format($weighing->tare_weight).' Kg'.($tareRecorded ? '' : ' · waktu tahap lama tidak tersedia')
                        : 'Tara belum dicatat.',
                    'Dilakukan oleh: Petugas Timbang sebelum limbah dimuat.',
                    $tareVerified
                        ? 'Tara telah diverifikasi oleh '.$tareVerifierRole.'.'
                        : ($approvedCurrentWeighing
                            ? 'Nilai Tara terbaru termasuk dalam hasil yang telah disetujui Supervisor.'
                            : ($supervisorCorrectionPending && $tareRecorded
                                ? 'Pencatatan Tara tetap selesai; perubahan terbaru menunggu persetujuan Supervisor.'
                                : 'Tara harus diverifikasi oleh '.Role::Weighing->label().'.')),
                    $tareRecorded
                        ? ($approvedCurrentWeighing
                            ? 'Hasil timbang terbaru telah disetujui Supervisor.'
                            : ($supervisorCorrectionPending
                                ? 'Tindakan berikutnya: Supervisor memeriksa dan menyetujui hasil terbaru.'
                                : 'Tahap berikutnya: verifikasi Tara, lalu Petugas Operasional menandai pemuatan selesai.'))
                        : 'Tindakan berikutnya: catat Tara pada antrean penimbangan.',
                ],
            ),
            $this->stage(
                6,
                'Pemuatan limbah',
                'Setelah Tara diverifikasi, kendaraan dimuati dan Petugas Operasional menandai pemuatan selesai.',
                $transaction->loading_completed_at ? 'completed' : ($status === TransactionStatus::AwaitingLoading ? 'active' : ($status === TransactionStatus::AwaitingGrossWeighing ? 'waiting' : 'pending')),
                $transaction->loading_completed_at,
                $transaction->loadingCompleter?->name,
                [
                    $transaction->loading_completed_at ? 'Pemuatan ditandai selesai.' : 'Pemuatan belum ditandai selesai.',
                    'Dilakukan oleh: Petugas Operasional setelah kendaraan ditimbang pada tahap Tara dan limbah dimuat.',
                    $transaction->loading_completed_at ? 'Tahap berikutnya: Petugas Timbang mencatat Bruto.' : 'Tindakan berikutnya: tandai pemuatan selesai.',
                ],
            ),
            $this->stage(
                7,
                'Penimbangan Bruto',
                'Berat kendaraan bermuatan dicatat; Netto dihitung otomatis dari Bruto dikurangi Tara.',
                $grossStageComplete ? 'completed' : (in_array($status, [TransactionStatus::AwaitingGrossWeighing, TransactionStatus::AwaitingGrossVerification], true) ? 'active' : ($weighing?->gross_weight !== null ? 'waiting' : 'pending')),
                $weighing?->gross_weighed_at,
                $weighing?->grossWeigher?->name ?? ($weighing?->gross_weight !== null ? $weighing?->weigher?->name : null),
                [
                    $weighing?->gross_weight !== null
                        ? 'Bruto: '.WeightFormatter::format($weighing->gross_weight).' Kg'
                        : 'Bruto belum dicatat.',
                    $weighing?->net_weight !== null
                        ? 'Netto: '.WeightFormatter::format($weighing->net_weight).' Kg'
                        : 'Netto belum dihitung.',
                    'Dilakukan oleh: Petugas Timbang setelah pemuatan selesai.',
                    $grossVerified
                        ? 'Bruto dan Netto telah diverifikasi oleh '.$grossVerifierRole.'.'
                        : ($approvedCurrentWeighing
                            ? 'Nilai Bruto dan Netto terbaru termasuk dalam hasil yang telah disetujui Supervisor.'
                            : ($supervisorCorrectionPending && $grossRecorded
                                ? 'Pencatatan Bruto dan perhitungan Netto tetap selesai; perubahan terbaru menunggu persetujuan Supervisor.'
                                : 'Bruto dan Netto harus diverifikasi oleh '.Role::Weighing->label().'.')),
                    $grossRecorded
                        ? ($approvedCurrentWeighing
                            ? 'Hasil timbang terbaru telah disetujui Supervisor.'
                            : ($supervisorCorrectionPending
                                ? 'Tindakan berikutnya: Supervisor memeriksa dan menyetujui hasil terbaru.'
                                : 'Netto dihitung otomatis oleh sistem sebagai Bruto dikurangi Tara.'))
                        : 'Tindakan berikutnya: catat Bruto pada antrean penimbangan.',
                ],
            ),
            $this->stage(
                8,
                'Netto dihitung',
                'Netto dihitung otomatis dari berat Bruto dikurangi berat Tara.',
                $grossRecorded ? 'completed' : ($weighing?->net_weight !== null ? 'issue' : 'pending'),
                $grossRecorded ? $weighing?->gross_weighed_at : null,
                $grossRecorded ? ($weighing?->grossWeigher?->name ?? $weighing?->weigher?->name) : null,
                [
                    $grossRecorded
                        ? 'Netto: '.WeightFormatter::format($weighing->net_weight).' Kg · dihitung dari Bruto '.WeightFormatter::format($weighing->gross_weight).' Kg dikurangi Tara '.WeightFormatter::format($weighing->tare_weight).' Kg.'
                        : 'Netto belum dihitung karena Bruto belum tercatat.',
                    $grossRecorded ? 'Perhitungan tersimpan bersama pencatatan Bruto.' : 'Tindakan berikutnya: catat Bruto setelah pemuatan selesai.',
                ],
            ),
            $this->stage(
                9,
                'Persetujuan Supervisor',
                'Supervisor memeriksa hasil timbang terbaru dan memberikan persetujuan akhir.',
                $supervisorStatus,
                $supervisorEventAt,
                $supervisorActor,
                $supervisorDetails,
            ),
            $this->stage(
                10,
                'Penyelesaian pengangkutan',
                'Pengangkutan selesai setelah penimbangan disetujui Supervisor.',
                $status === TransactionStatus::Approved ? 'completed' : ($cancelled || $status === TransactionStatus::SupervisorRejected ? 'issue' : 'waiting'),
                $completionEvent?->created_at ?? $transaction->completed_at,
                $completionEvent?->user?->name ?? $transaction->completer?->name,
                [
                    $transaction->loading_completed_at ? 'Pemuatan: selesai.' : 'Pemuatan: belum ditandai selesai.',
                    $grossRecorded ? 'Penimbangan: Bruto dan Netto sudah tercatat.' : 'Penimbangan: menunggu Bruto dan perhitungan Netto.',
                    $waybill ? 'Surat Jalan: tersedia · '.$waybill->original_name : 'Surat Jalan: belum tersedia.',
                    'Dokumen pendukung terbaru: '.$supplementaryDocumentCount,
                    $status === TransactionStatus::Approved
                        ? 'Hasil disetujui Supervisor. Invoice dan pembayaran dicatat sebagai administrasi terpisah.'
                        : 'Hasil timbang belum final. Persetujuan Supervisor masih diperlukan.',
                ],
            ),
            $this->stage(
                11,
                'Invoice dan pembayaran vendor',
                'Catat invoice setelah vendor mengirim tagihan. Catat pembayaran terpisah setelah ada informasi pembayaran aktual.',
                $invoiceRecordedAt ? 'completed' : ($status === TransactionStatus::Approved ? 'active' : 'pending'),
                $invoiceRecordedAt,
                $invoiceRecorder?->name,
                [
                    $invoiceDetails,
                    'Satu invoice dapat memuat satu atau beberapa transaksi dari vendor yang sama.',
                    'Nilai invoice adalah jumlah porsi tagihan yang dialokasikan ke transaksi-transaksi tersebut.',
                    'Biaya layanan dicatat terpisah untuk analisis biaya vendor; tidak otomatis ditambahkan lagi ke total invoice.',
                    'Status lunas hanya berdasarkan riwayat pembayaran yang dicatat, bukan karena pengangkutan selesai.',
                    'Langkah ini tidak menahan penyelesaian pengangkutan.',
                ],
            ),
        ];
    }

    /**
     * @param  list<string>  $details
     * @return array{
     *     number:int,
     *     title:string,
     *     description:string,
     *     status:string,
     *     occurred_at:mixed,
     *     actor:?string,
     *     details:list<string>,
     *     action_url:?string,
     *     action_label:?string
     * }
     */
    private function stage(
        int $number,
        string $title,
        string $description,
        string $status,
        ?Carbon $occurredAt,
        ?string $actor,
        array $details,
        ?string $actionUrl = null,
        ?string $actionLabel = null,
    ): array {
        return [
            'number' => $number,
            'title' => $title,
            'description' => $description,
            'status' => $status,
            'occurred_at' => $occurredAt,
            'actor' => $actor,
            'details' => $details,
            'action_url' => $actionUrl,
            'action_label' => $actionLabel,
        ];
    }
}
