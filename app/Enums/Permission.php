<?php

namespace App\Enums;

enum Permission: string
{
    case DashboardView = 'dashboard.view';
    case ProfileView = 'profile.view';
    case TransactionsView = 'transactions.view';
    case TransactionsManage = 'transactions.manage';
    case TransportCreate = 'transport.create';
    case TransportUpdate = 'transport.update';
    case TransportSubmit = 'transport.submit';
    case MasterDataManage = 'master-data.manage';
    case MasterDataProposalsView = 'master-data.proposals.view';
    case MasterDataProposalsSubmit = 'master-data.proposals.submit';
    case MasterDataProposalsReview = 'master-data.proposals.review';
    case DocumentsManage = 'documents.manage';
    case DocumentsVerify = 'documents.verify';
    case DocumentsDownload = 'documents.download';
    case WeighingAccess = 'weighing.access';
    case WeighingRecord = 'weighing.record';
    case WeighingCorrection = 'weighing.correction';
    case ApprovalsAccess = 'approvals.access';
    case ApprovalsDecide = 'approvals.decide';
    case VerificationApprove = 'verification.approve';
    case VerificationReject = 'verification.reject';
    case VerificationRevision = 'verification.revision';
    case ReportsView = 'reports.view';
    case ReportsExport = 'reports.export';
    case InvoicesManage = 'invoices.manage';
    case InvoiceReportsView = 'invoices.reports';
    case InvoiceReportsExport = 'invoices.reports.export';
    case UsersManage = 'users.manage';
    case UsersView = 'users.view';
    case UsersCreate = 'users.create';
    case UsersUpdate = 'users.update';
    case UsersDeactivate = 'users.deactivate';
    case AdminsManage = 'admins.manage';
    case DigitalEducationManage = 'digital-education.manage';
    case PublicPagesManage = 'public-pages.manage';
    case VendorsManage = 'master-data.vendors.manage';
    case WasteTypesManage = 'master-data.waste-types.manage';
    case VehiclesManage = 'master-data.vehicles.manage';
    case LocationsManage = 'master-data.locations.manage';
    case VendorRatesManage = 'master-data.vendor-rates.manage';
    case RolesView = 'roles.view';
    case RolesManage = 'roles.manage';
    case ActivityView = 'activity.view';
    case SettingsManage = 'settings.manage';

    public function label(): string
    {
        return match ($this) {
            self::DashboardView => 'Melihat dashboard internal',
            self::ProfileView => 'Melihat profil sendiri',
            self::TransactionsView => 'Lihat pengangkutan',
            self::TransactionsManage => 'Permission lama: kelola jadwal dan transaksi',
            self::TransportCreate => 'Membuat jadwal pengangkutan',
            self::TransportUpdate => 'Mengubah dan membatalkan pengangkutan',
            self::TransportSubmit => 'Mengirim pengangkutan ke tahap berikutnya',
            self::MasterDataManage => 'Kelola master data operasional',
            self::MasterDataProposalsView => 'Melihat riwayat pengajuan data referensi',
            self::MasterDataProposalsSubmit => 'Mengajukan usulan master data',
            self::MasterDataProposalsReview => 'Meninjau usulan master data',
            self::DocumentsManage => 'Unggah dokumen pengangkutan',
            self::DocumentsVerify => 'Verifikasi dokumen',
            self::DocumentsDownload => 'Unduh dokumen dan bukti timbang',
            self::WeighingAccess => 'Lihat antrean dan riwayat timbang',
            self::WeighingRecord => 'Catat penimbangan',
            self::WeighingCorrection => 'Ajukan koreksi timbang',
            self::ApprovalsAccess => 'Lihat antrean persetujuan',
            self::ApprovalsDecide => 'Permission lama: keputusan persetujuan',
            self::VerificationApprove => 'Menyetujui transaksi atau koreksi timbang',
            self::VerificationReject => 'Menolak transaksi atau koreksi timbang',
            self::VerificationRevision => 'Meminta revisi transaksi',
            self::ReportsView => 'Lihat laporan tonase',
            self::ReportsExport => 'Mengekspor laporan tonase',
            self::InvoicesManage => 'Kelola biaya dan invoice',
            self::InvoiceReportsView => 'Lihat laporan invoice',
            self::InvoiceReportsExport => 'Mengekspor laporan invoice',
            self::UsersManage => 'Permission lama: mengelola akun pengguna',
            self::UsersView => 'Melihat daftar pengguna',
            self::UsersCreate => 'Membuat akun pengguna',
            self::UsersUpdate => 'Mengubah akun pengguna',
            self::UsersDeactivate => 'Mengaktifkan atau menonaktifkan pengguna',
            self::AdminsManage => 'Mengelola akun Administrator',
            self::DigitalEducationManage => 'Kelola Digitalisasi & Edukasi',
            self::PublicPagesManage => 'Kelola Halaman Publik',
            self::VendorsManage => 'Kelola vendor',
            self::WasteTypesManage => 'Kelola barang/material',
            self::VehiclesManage => 'Kelola kendaraan dan sopir',
            self::LocationsManage => 'Kelola perusahaan, lokasi, dan gudang',
            self::VendorRatesManage => 'Kelola tarif vendor',
            self::RolesView => 'Melihat role dan permission',
            self::RolesManage => 'Mengelola hak akses role',
            self::ActivityView => 'Melihat riwayat aktivitas',
            self::SettingsManage => 'Mengelola konfigurasi sistem',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::DashboardView,
            self::ProfileView => 'Workspace',
            self::TransactionsView,
            self::TransactionsManage,
            self::TransportCreate,
            self::TransportUpdate,
            self::TransportSubmit,
            self::MasterDataManage,
            self::MasterDataProposalsView,
            self::MasterDataProposalsSubmit,
            self::MasterDataProposalsReview => 'Pengangkutan dan data',
            self::DocumentsManage,
            self::DocumentsVerify,
            self::DocumentsDownload => 'Dokumen',
            self::WeighingAccess,
            self::WeighingRecord,
            self::WeighingCorrection => 'Penimbangan',
            self::ApprovalsAccess,
            self::ApprovalsDecide,
            self::VerificationApprove,
            self::VerificationReject,
            self::VerificationRevision => 'Persetujuan',
            self::ReportsView,
            self::ReportsExport,
            self::InvoicesManage,
            self::InvoiceReportsView,
            self::InvoiceReportsExport => 'Laporan dan administrasi',
            self::UsersManage,
            self::UsersView,
            self::UsersCreate,
            self::UsersUpdate,
            self::UsersDeactivate,
            self::AdminsManage,
            self::DigitalEducationManage,
            self::PublicPagesManage,
            self::VendorsManage,
            self::WasteTypesManage,
            self::VehiclesManage,
            self::LocationsManage,
            self::VendorRatesManage,
            self::RolesView,
            self::RolesManage,
            self::SettingsManage => 'Administrasi sistem',
            self::ActivityView => 'Workspace',
        };
    }

    /**
     * Roles receive these grants when the permission catalog is first installed.
     * Administrators can change the grants from the role-access screen.
     *
     * @return list<Role>
     */
    public function roles(): array
    {
        return match ($this) {
            self::DashboardView,
            self::ProfileView => Role::cases(),
            self::TransactionsView => [Role::Operational, Role::Supervisor],
            self::DocumentsDownload => [Role::Operational, Role::Weighing, Role::Supervisor],
            self::TransportCreate,
            self::TransportUpdate,
            self::TransportSubmit,
            self::DocumentsManage,
            self::InvoicesManage,
            self::InvoiceReportsExport => [Role::Operational],
            self::MasterDataManage,
            self::MasterDataProposalsReview => [Role::Admin],
            self::MasterDataProposalsSubmit => [Role::Operational],
            self::MasterDataProposalsView => [Role::Operational],
            self::DocumentsVerify,
            self::ApprovalsAccess,
            self::VerificationApprove,
            self::VerificationReject,
            self::VerificationRevision => [Role::Supervisor],
            self::ReportsView,
            self::ReportsExport => [Role::Supervisor, Role::Operational],
            self::InvoiceReportsView => [Role::Operational, Role::Supervisor],
            self::WeighingAccess,
            self::WeighingRecord,
            self::WeighingCorrection => [Role::Weighing],
            self::UsersView,
            self::UsersCreate,
            self::UsersUpdate,
            self::UsersDeactivate,
            self::RolesView,
            self::RolesManage,
            self::SettingsManage => [Role::Admin],
            self::ActivityView => [Role::Admin],
            self::TransactionsManage,
            self::ApprovalsDecide,
            self::UsersManage,
            self::AdminsManage,
            self::DigitalEducationManage,
            self::PublicPagesManage,
            self::VendorsManage,
            self::WasteTypesManage,
            self::VehiclesManage,
            self::LocationsManage,
            self::VendorRatesManage => [],
        };
    }

    public function isAdministratorOnly(): bool
    {
        return in_array($this, [
            self::UsersView,
            self::UsersCreate,
            self::UsersUpdate,
            self::UsersDeactivate,
            self::UsersManage,
            self::AdminsManage,
            self::DigitalEducationManage,
            self::PublicPagesManage,
            self::VendorsManage,
            self::WasteTypesManage,
            self::VehiclesManage,
            self::LocationsManage,
            self::VendorRatesManage,
            self::MasterDataManage,
            self::MasterDataProposalsReview,
            self::RolesView,
            self::RolesManage,
            self::SettingsManage,
        ], true);
    }

    public function isDeprecated(): bool
    {
        return in_array($this, [
            self::TransactionsManage,
            self::ApprovalsDecide,
            self::UsersManage,
            self::MasterDataManage,
            self::SettingsManage,
        ], true);
    }

    public function isAccountSpecific(): bool
    {
        return in_array($this, [
            self::DigitalEducationManage,
            self::PublicPagesManage,
            self::VendorsManage,
            self::WasteTypesManage,
            self::VehiclesManage,
            self::LocationsManage,
            self::VendorRatesManage,
        ], true);
    }

    /**
     * @return list<string>
     */
    public function implies(): array
    {
        return match ($this) {
            self::TransactionsManage => [self::TransactionsView->value],
            self::WeighingRecord => [self::WeighingAccess->value],
            self::DocumentsManage,
            self::DocumentsVerify => [self::DocumentsDownload->value],
            self::TransportCreate,
            self::TransportUpdate,
            self::TransportSubmit => [self::TransactionsView->value],
            self::VerificationApprove,
            self::VerificationReject,
            self::VerificationRevision => [self::ApprovalsAccess->value],
            self::ReportsExport => [self::ReportsView->value],
            self::InvoiceReportsExport => [self::InvoiceReportsView->value],
            self::UsersCreate,
            self::UsersUpdate,
            self::UsersDeactivate => [self::UsersView->value],
            self::RolesManage => [self::RolesView->value],
            self::ApprovalsDecide => [
                self::ApprovalsAccess->value,
                self::DocumentsDownload->value,
            ],
            default => [],
        };
    }
}
