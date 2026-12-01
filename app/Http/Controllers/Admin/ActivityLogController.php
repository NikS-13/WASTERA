<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Enums\TransactionStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityLogController extends Controller
{
    private const EVENT_LABELS = [
        'auth.admin_login' => 'Masuk ke panel Admin',
        'auth.login' => 'Masuk ke sistem',
        'auth.logout' => 'Keluar dari sistem',
        'auth.password_reset' => 'Kata sandi diperbarui',
        'admin.access_change_approved' => 'Perubahan akses Admin disetujui',
        'admin.access_change_rejected' => 'Perubahan akses Admin ditolak',
        'admin.access_change_requested' => 'Perubahan akses Admin diajukan',
        'admin.created' => 'Admin ditambahkan',
        'admin.updated' => 'Data Admin diperbarui',
        'admin.status_changed' => 'Status Admin diubah',
        'admin.password_reset_link_sent' => 'Tautan pengaturan kata sandi Admin dikirim',
        'approval.decided' => 'Keputusan persetujuan dicatat',
        'document.archived' => 'Dokumen diarsipkan',
        'document.replaced' => 'Dokumen diganti',
        'document.uploaded' => 'Dokumen diunggah',
        'document.verified' => 'Dokumen diperiksa',
        'education_quiz_question.created' => 'Pertanyaan kuis ditambahkan',
        'education_quiz_question.deleted' => 'Pertanyaan kuis dihapus',
        'education_quiz_question.updated' => 'Pertanyaan kuis diperbarui',
        'invoice.recorded' => 'Tagihan dicatat',
        'invoice.updated' => 'Tagihan diperbarui',
        'master_data.created' => 'Data baru ditambahkan',
        'master_data.deleted' => 'Data dihapus',
        'master_data.status_changed' => 'Status data diubah',
        'master_data.updated' => 'Data diperbarui',
        'master_data_proposal.approved' => 'Usulan data disetujui',
        'master_data_proposal.processed' => 'Usulan data diperiksa',
        'master_data_proposal.rejected' => 'Usulan data ditolak',
        'master_data_proposal.submitted' => 'Usulan data dikirim',
        'public_content.created' => 'Konten publik ditambahkan',
        'public_content.deleted' => 'Konten publik dihapus',
        'public_content.updated' => 'Konten publik diperbarui',
        'public_page_section.content_reset' => 'Konten halaman dipulihkan',
        'public_page_section.content_updated' => 'Konten halaman diperbarui',
        'public_page_section.created' => 'Bagian halaman ditambahkan',
        'public_page_section.deleted' => 'Bagian halaman dihapus',
        'public_page_section.publication_toggled' => 'Status tayang halaman diubah',
        'public_page_section.updated' => 'Bagian halaman diperbarui',
        'role.permissions_change_requested' => 'Perubahan hak akses diajukan',
        'role.permissions_updated' => 'Hak akses peran diperbarui',
        'tonnage_simulator_settings.updated' => 'Pengaturan simulasi tonase diperbarui',
        'transport.cancelled' => 'Pengangkutan dibatalkan',
        'transport.completed' => 'Pengangkutan selesai',
        'transport.created' => 'Pengangkutan dibuat',
        'transport.loading_completed' => 'Pemuatan selesai',
        'transport.marked_in_transit' => 'Kendaraan mulai dalam perjalanan',
        'transport.sent_to_weighing' => 'Kendaraan tiba untuk ditimbang',
        'transport.submitted_for_monitoring' => 'Data pengangkutan dikirim untuk diperiksa',
        'transport.updated' => 'Informasi pengangkutan diperbarui',
        'user.access_change_requested' => 'Perubahan akses pengguna diajukan',
        'user.admin_access_reset' => 'Data akun Admin diperbarui',
        'user.admin_bootstrapped' => 'Akun Admin dibuat',
        'user.created' => 'Pengguna ditambahkan',
        'user.password_reset_link_sent' => 'Tautan pengaturan kata sandi dikirim',
        'user.status_changed' => 'Status pengguna diubah',
        'user.updated' => 'Data pengguna diperbarui',
        'vendor_bank_account.created' => 'Rekening vendor ditambahkan',
        'vendor_bank_account.status_changed' => 'Status rekening vendor diubah',
        'vendor_bank_account.updated' => 'Rekening vendor diperbarui',
        'vendor_invoice.payment_recorded' => 'Pembayaran tagihan dicatat',
        'vendor_invoice.payment_status_updated' => 'Status pembayaran diperbarui',
        'vendor_invoice.recorded' => 'Tagihan vendor dicatat',
        'vendor_invoice.updated' => 'Tagihan vendor diperbarui',
        'vendor_invoice.xendit_payout_accepted' => 'Pembayaran ke vendor diterima',
        'vendor_invoice.xendit_payout_rejected' => 'Pembayaran ke vendor ditolak',
        'vendor_invoice.xendit_payout_started' => 'Pembayaran ke vendor diproses',
        'vendor_invoice.xendit_payout_uncertain' => 'Status pembayaran ke vendor perlu diperiksa',
        'vendor_invoice.xendit_payout_status_updated' => 'Status pembayaran ke vendor diperbarui',
        'vendor_invoice.xendit_receipt_generated' => 'Bukti pembayaran dibuat',
        'vendor_invoice_reminder_settings.updated' => 'Pengingat tagihan vendor diperbarui',
        'weighing.correction_decided' => 'Permintaan perbaikan hasil timbang diputuskan',
        'weighing.correction_requested' => 'Perbaikan hasil timbang diajukan',
        'weighing.evidence_replaced' => 'Bukti timbang diganti',
        'weighing.gross_recorded' => 'Berat kendaraan bermuatan dicatat',
        'weighing.tare_recorded' => 'Berat kendaraan kosong dicatat',
    ];

    private const SUMMARY_FIELD_LABELS = [
        'account_holder_name' => 'Pemilik rekening',
        'account_number_last_four' => 'Empat digit terakhir rekening',
        'access_modules' => 'Menu yang diberikan',
        'address' => 'Alamat',
        'amount' => 'Nominal',
        'arrived_at' => 'Waktu tiba',
        'bank_name' => 'Bank',
        'contact_name' => 'Nama kontak',
        'decision' => 'Keputusan',
        'destination_location_name' => 'Lokasi tujuan',
        'due_date' => 'Batas pembayaran',
        'email' => 'Email',
        'gross_weight' => 'Berat kendaraan bermuatan',
        'iml_number' => 'Nomor izin masuk',
        'invoice_date' => 'Tanggal tagihan',
        'invoice_number' => 'Nomor tagihan',
        'is_active' => 'Status',
        'name' => 'Nama',
        'net_weight' => 'Berat muatan',
        'new_account' => 'Akun baru',
        'origin_location_name' => 'Lokasi asal',
        'payment_reference' => 'Referensi pembayaran',
        'payment_status' => 'Status pembayaran',
        'permission_mode' => 'Pengaturan akses',
        'permissions' => 'Hak akses',
        'phone' => 'Nomor telepon',
        'plate_number' => 'Nomor kendaraan',
        'provider_status' => 'Status pembayaran',
        'reason' => 'Alasan',
        'resource' => 'Jenis data',
        'role' => 'Peran',
        'scheduled_at' => 'Jadwal',
        'status' => 'Status',
        'street_line_1' => 'Alamat jalan',
        'tare_weight' => 'Berat kendaraan kosong',
        'title' => 'Judul',
        'total_amount' => 'Total tagihan',
        'transaction_number' => 'Nomor pengangkutan',
        'type' => 'Jenis',
        'vendor_name' => 'Vendor',
        'verification_status' => 'Status dokumen',
        'waste_type_name' => 'Nama Barang',
    ];

    private const RESOURCE_LABELS = [
        'admins' => 'Admin',
        'locations' => 'Lokasi',
        'vendor-rates' => 'Tarif vendor',
        'vendors' => 'Vendor',
        'vehicles' => 'Kendaraan',
        'waste-types' => 'Barang/Material',
    ];

    private const VALUE_LABELS = [
        'active' => 'Aktif',
        'approved' => 'Disetujui',
        'awaiting_administration' => 'Menunggu kelengkapan data',
        'awaiting_approval' => 'Menunggu persetujuan',
        'awaiting_gross_weighing' => 'Menunggu timbang akhir',
        'awaiting_loading' => 'Menunggu pemuatan',
        'awaiting_weighing' => 'Menunggu penimbangan',
        'cancelled' => 'Dibatalkan',
        'completed' => 'Selesai',
        'custom' => 'Pengaturan khusus',
        'failed' => 'Gagal',
        'in_transit' => 'Dalam perjalanan',
        'inactive' => 'Nonaktif',
        'needs_revision' => 'Perlu diperbaiki',
        'paid' => 'Lunas',
        'partial' => 'Dibayar sebagian',
        'pending' => 'Menunggu',
        'processing' => 'Sedang diproses',
        'rejected' => 'Ditolak',
        'revision_required' => 'Perlu diperbaiki',
        'scheduled' => 'Terjadwal',
        'unpaid' => 'Belum dibayar',
        'verified' => 'Terverifikasi',
    ];

    public function __invoke(Request $request): View
    {
        $searchTerm = trim($request->string('q')->toString());
        $matchingEventKeys = array_keys(array_filter(
            self::EVENT_LABELS,
            fn (string $label): bool => $searchTerm !== '' && mb_stripos($label, $searchTerm) !== false,
        ));

        $activities = AuditLog::query()
            ->with('user')
            ->when($searchTerm !== '', function ($query) use ($searchTerm, $matchingEventKeys): void {
                $term = '%'.$searchTerm.'%';
                $query->where(function ($query) use ($term, $matchingEventKeys): void {
                    $query->where('event', 'like', $term)
                        ->orWhereHas('user', function ($query) use ($term): void {
                            $query->where('name', 'like', $term)->orWhere('email', 'like', $term);
                        });

                    if ($matchingEventKeys !== []) {
                        $query->orWhereIn('event', $matchingEventKeys);
                    }
                });
            })
            ->orderByDesc('created_at')
            ->paginate(25)
            ->withQueryString();

        $activities->through(function (AuditLog $activity): AuditLog {
            $activity->setAttribute('display_event', self::EVENT_LABELS[$activity->event] ?? 'Aktivitas lainnya');
            $activity->setAttribute('summary_items', $this->summaryItems($activity->properties ?? []));

            return $activity;
        });

        return view('admin.activity', [
            'activities' => $activities,
            'layout' => $request->routeIs('admin.activities.index') ? 'layouts.admin' : 'layouts.workspace',
        ]);
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return list<string>
     */
    private function summaryItems(array $properties): array
    {
        $items = [];
        $before = is_array($properties['before'] ?? null) ? $properties['before'] : [];
        $after = is_array($properties['after'] ?? null) ? $properties['after'] : [];

        foreach ($after as $key => $value) {
            if (! array_key_exists($key, $before) || $before[$key] === $value) {
                continue;
            }

            $label = self::SUMMARY_FIELD_LABELS[$key] ?? null;
            $beforeValue = $label === null ? null : $this->formatSummaryValue($key, $before[$key]);
            $afterValue = $label === null ? null : $this->formatSummaryValue($key, $value);

            if ($beforeValue !== null && $afterValue !== null) {
                $items[] = $label.': '.$beforeValue.' → '.$afterValue;
            }
        }

        foreach (['values', 'after'] as $group) {
            $values = is_array($properties[$group] ?? null) ? $properties[$group] : [];

            foreach ($values as $key => $value) {
                if ($group === 'after' && array_key_exists($key, $before)) {
                    continue;
                }

                $label = self::SUMMARY_FIELD_LABELS[$key] ?? null;
                $formattedValue = $label === null ? null : $this->formatSummaryValue($key, $value);

                if ($formattedValue !== null) {
                    $items[] = $label.': '.$formattedValue;
                }
            }
        }

        foreach ($properties as $key => $value) {
            if (in_array($key, ['before', 'after', 'values'], true)) {
                continue;
            }

            $label = self::SUMMARY_FIELD_LABELS[$key] ?? null;
            $formattedValue = $label === null ? null : $this->formatSummaryValue($key, $value);

            if ($formattedValue !== null) {
                $items[] = $label.': '.$formattedValue;
            }
        }

        return array_slice(array_values(array_unique($items)), 0, 4);
    }

    private function formatSummaryValue(string $key, mixed $value): ?string
    {
        if (is_bool($value)) {
            return $key === 'is_active'
                ? ($value ? 'Aktif' : 'Nonaktif')
                : ($value ? 'Ya' : 'Tidak');
        }

        if (is_array($value)) {
            if (in_array($key, ['access_modules', 'permissions'], true)) {
                return count($value).' akses';
            }

            return null;
        }

        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if ($key === 'resource') {
            return self::RESOURCE_LABELS[$value] ?? null;
        }

        if ($key === 'role') {
            return Role::tryFrom($value)?->label();
        }

        if ($key === 'permission_mode') {
            return match ($value) {
                'custom' => 'Pengaturan khusus',
                'role' => 'Mengikuti peran',
                default => null,
            };
        }

        if ($key === 'decision') {
            return match ($value) {
                'approved', 'approve' => 'Disetujui',
                'rejected', 'reject' => 'Ditolak',
                default => null,
            };
        }

        if (in_array($key, ['status', 'payment_status', 'provider_status', 'verification_status'], true)) {
            return self::VALUE_LABELS[$value]
                ?? TransactionStatus::tryFrom($value)?->label();
        }

        if ($key === 'type') {
            return match ($value) {
                'add' => 'Penambahan',
                'update' => 'Perubahan',
                default => null,
            };
        }

        return $value;
    }
}
