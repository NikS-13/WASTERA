<?php

namespace App\Services;

use App\Enums\TransactionStatus;
use App\Models\AuditLog;
use App\Models\TransportDocument;
use App\Models\TransportTransaction;
use Illuminate\Support\Carbon;

class TransportProgressTimeline
{
    /**
     * @return list<array{
     *     number:int,
     *     title:string,
     *     description:string,
     *     status:string,
     *     occurred_at:?Carbon,
     *     actor:?string,
     *     details:list<string>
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
        $supplementaryDocumentCount = $documents->count() - $waybills->count();
        $weighing = $transaction->currentWeighing;
        $tareRecorded = $weighing?->tare_weight !== null && $weighing->tare_weighed_at !== null;
        $grossRecorded = $weighing?->gross_weight !== null
            && $weighing->net_weight !== null
            && $weighing->gross_weighed_at !== null;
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
        $cancelled = in_array($status, [TransactionStatus::Cancelled, TransactionStatus::Rejected], true);

        return [
            $this->stage(
                1,
                'Informasi IML',
                'Nomor referensi izin masuk dicatat berdasarkan daftar dari DCO.',
                $transaction->iml_number && $transaction->iml_recorded_at ? 'completed' : 'waiting',
                $transaction->iml_recorded_at,
                $transaction->imlRecorder?->name,
                [
                    $transaction->iml_number ? 'Nomor IML: '.$transaction->iml_number : 'Nomor IML belum tercatat.',
                    'Dilakukan oleh: Petugas Operasional, saat data pengangkutan disiapkan.',
                    $transaction->iml_number ? 'Tahap ini telah selesai.' : 'Tindakan berikutnya: isi Nomor IML pada transaksi.',
                ],
            ),
            $this->stage(
                2,
                'Data pengangkutan dibuat',
                'Jenis limbah, vendor, kendaraan, lokasi, dan jadwal disimpan dalam transaksi.',
                'completed',
                $transaction->created_at,
                $transaction->creator?->name,
                [
                    'Nomor transaksi: '.$transaction->transaction_number,
                    'Dilakukan oleh: Petugas Operasional.',
                    'Tahap berikutnya: tandai kendaraan dalam perjalanan.',
                ],
            ),
            $this->stage(
                3,
                'Surat Jalan diunggah',
                'Petugas Operasional mengunggah Surat Jalan sebagai dokumen penyelesaian pengangkutan.',
                $waybill ? 'completed' : ($status === TransactionStatus::Scheduled ? 'active' : 'waiting'),
                $waybill?->created_at,
                $waybill?->uploader?->name,
                [
                    $waybill ? 'Status dokumen: tersedia · '.$waybill->original_name : 'Surat Jalan belum diunggah.',
                    'Dilakukan oleh: Petugas Operasional atau akun dengan izin kelola dokumen.',
                    'Kapan dilakukan: setelah dokumen fisik tersedia; dapat diunggah sebelum atau sesudah penimbangan.',
                    $waybill ? 'Tahap dokumen utama telah tersedia.' : 'Tindakan berikutnya: unggah Surat Jalan agar transaksi dapat dinyatakan selesai.',
                ],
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
                'Petugas Timbang mencatat berat kendaraan kosong dan bukti timbang.',
                $tareRecorded ? 'completed' : ($status === TransactionStatus::AwaitingWeighing ? 'active' : ($weighing?->tare_weight !== null ? 'waiting' : 'pending')),
                $weighing?->tare_weighed_at,
                $weighing?->tareWeigher?->name ?? $weighing?->weigher?->name,
                [
                    $weighing?->tare_weight !== null
                        ? 'Tara: '.number_format((float) $weighing->tare_weight, 3, ',', '.').($tareRecorded ? '' : ' · waktu tahap lama tidak tersedia')
                        : 'Tara belum dicatat.',
                    'Dilakukan oleh: Petugas Timbang sebelum limbah dimuat.',
                    'Wajib: berat kendaraan kosong, waktu timbang, dan bukti timbang Tara.',
                    $tareRecorded ? 'Tahap berikutnya: Petugas Operasional menandai pemuatan selesai.' : 'Tindakan berikutnya: catat Tara pada antrean penimbangan.',
                ],
            ),
            $this->stage(
                6,
                'Pemuatan limbah',
                'Setelah Tara, kendaraan dimuati dan Petugas Operasional menandai pemuatan selesai.',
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
                $grossRecorded ? 'completed' : ($status === TransactionStatus::AwaitingGrossWeighing ? 'active' : ($weighing?->gross_weight !== null ? 'waiting' : 'pending')),
                $weighing?->gross_weighed_at,
                $weighing?->grossWeigher?->name ?? ($weighing?->gross_weight !== null ? $weighing?->weigher?->name : null),
                [
                    $weighing?->gross_weight !== null
                        ? 'Bruto: '.number_format((float) $weighing->gross_weight, 3, ',', '.')
                        : 'Bruto belum dicatat.',
                    $weighing?->net_weight !== null
                        ? 'Netto: '.number_format((float) $weighing->net_weight, 3, ',', '.')
                        : 'Netto belum dihitung.',
                    'Dilakukan oleh: Petugas Timbang setelah pemuatan selesai.',
                    'Wajib: berat kendaraan bermuatan, waktu timbang, dan bukti timbang Bruto.',
                    $grossRecorded ? 'Netto dihitung otomatis oleh sistem sebagai Bruto dikurangi Tara.' : 'Tindakan berikutnya: catat Bruto pada antrean penimbangan.',
                ],
            ),
            $this->stage(
                8,
                'Penyelesaian pengangkutan',
                'Pengangkutan selesai setelah pemuatan, penimbangan Bruto/Netto, dan Surat Jalan tersedia.',
                $status === TransactionStatus::Completed ? 'completed' : ($cancelled ? 'issue' : ($status === TransactionStatus::AwaitingAdministration ? 'active' : 'waiting')),
                $transaction->completed_at,
                $transaction->completer?->name,
                [
                    $transaction->loading_completed_at ? 'Pemuatan: selesai.' : 'Pemuatan: belum ditandai selesai.',
                    $grossRecorded ? 'Penimbangan: Bruto dan Netto sudah tercatat.' : 'Penimbangan: menunggu Bruto dan perhitungan Netto.',
                    $waybill ? 'Surat Jalan: tersedia · '.$waybill->original_name : 'Surat Jalan: belum tersedia.',
                    'Dokumen pendukung terbaru: '.$supplementaryDocumentCount,
                    $status === TransactionStatus::Completed
                        ? 'Pengangkutan selesai. Invoice dan pembayaran dicatat sebagai administrasi terpisah.'
                        : 'Tindakan berikutnya: lengkapi persyaratan pengangkutan yang belum selesai.',
                ],
            ),
            $this->stage(
                9,
                'Invoice dan pembayaran vendor',
                'Catat invoice setelah vendor mengirim tagihan. Catat pembayaran terpisah setelah ada informasi pembayaran aktual.',
                $invoiceRecordedAt ? 'completed' : ($status === TransactionStatus::Completed ? 'active' : 'pending'),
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
            $this->stage(
                10,
                'Pemantauan Supervisor dan rekapitulasi',
                'Supervisor dapat memantau status serta hasil pengangkutan. Netto masuk rekapitulasi setelah pengangkutan selesai.',
                $status === TransactionStatus::Completed ? 'completed' : ($cancelled ? 'issue' : 'active'),
                $transaction->completed_at,
                $transaction->completer?->name,
                [
                    $status === TransactionStatus::Completed
                        ? 'Tonase Netto tersedia di rekapitulasi.'
                        : ($status === TransactionStatus::Approved
                            ? 'Status disetujui berasal dari alur lama; riwayat tidak diubah otomatis.'
                            : ($cancelled ? 'Transaksi berstatus '.$status->label().'.' : 'Pemantauan tersedia selama transaksi berjalan.')),
                    'Persetujuan wajib tidak diperlukan pada alur pengangkutan baru.',
                    'Permintaan koreksi timbang tetap ditangani Supervisor melalui Verifikasi dan Persetujuan.',
                ],
            ),
        ];
    }

    /**
     * @param list<string> $details
     * @return array{number:int, title:string, description:string, status:string, occurred_at:mixed, actor:?string, details:list<string>}
     */
    private function stage(
        int $number,
        string $title,
        string $description,
        string $status,
        ?Carbon $occurredAt,
        ?string $actor,
        array $details,
    ): array {
        return [
            'number' => $number,
            'title' => $title,
            'description' => $description,
            'status' => $status,
            'occurred_at' => $occurredAt,
            'actor' => $actor,
            'details' => $details,
        ];
    }
}
