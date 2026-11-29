<?php

namespace App\Support;

use App\Enums\Permission;
use App\Enums\Role;

final class UserAccessModules
{
    /**
     * @return array<string, array<string, array{label: string, menu_permission: string, permissions: list<string>}>>
     */
    public static function groupsForRole(Role $role): array
    {
        return match ($role) {
            Role::Operational => [
                'MENU UTAMA' => [
                    'operational-transport' => [
                        'label' => 'Pengangkutan Limbah',
                        'menu_permission' => Permission::TransactionsView->value,
                        'permissions' => [
                            Permission::TransactionsView->value,
                            Permission::TransportCreate->value,
                            Permission::TransportUpdate->value,
                            Permission::TransportSubmit->value,
                            Permission::DocumentsManage->value,
                            Permission::DocumentsDownload->value,
                            Permission::InvoicesManage->value,
                        ],
                    ],
                    'operational-tonnage' => [
                        'label' => 'Rekapitulasi Tonase',
                        'menu_permission' => Permission::ReportsView->value,
                        'permissions' => [
                            Permission::ReportsView->value,
                            Permission::ReportsExport->value,
                        ],
                    ],
                    'operational-reports' => [
                        'label' => 'Laporan',
                        'menu_permission' => Permission::InvoiceReportsView->value,
                        'permissions' => [
                            Permission::InvoiceReportsView->value,
                            Permission::InvoiceReportsExport->value,
                        ],
                    ],
                ],
                'PENGAJUAN DATA REFERENSI' => [
                    'proposals-history' => [
                        'label' => 'Riwayat Pengajuan',
                        'menu_permission' => Permission::MasterDataProposalsView->value,
                        'permissions' => [Permission::MasterDataProposalsView->value],
                    ],
                    'proposals-create' => [
                        'label' => 'Buat Pengajuan',
                        'menu_permission' => Permission::MasterDataProposalsSubmit->value,
                        'permissions' => [Permission::MasterDataProposalsSubmit->value],
                    ],
                ],
            ],
            Role::Weighing => [
                'MENU UTAMA' => [
                    'weighing' => [
                        'label' => 'Penimbangan',
                        'menu_permission' => Permission::WeighingAccess->value,
                        'permissions' => [
                            Permission::WeighingAccess->value,
                            Permission::WeighingRecord->value,
                            Permission::WeighingCorrection->value,
                            Permission::DocumentsDownload->value,
                        ],
                    ],
                ],
            ],
            Role::Supervisor => [
                'MENU UTAMA' => [
                    'supervisor-transport' => [
                        'label' => 'Pengangkutan Limbah',
                        'menu_permission' => Permission::TransactionsView->value,
                        'permissions' => [
                            Permission::TransactionsView->value,
                            Permission::DocumentsDownload->value,
                        ],
                    ],
                    'supervisor-verification' => [
                        'label' => 'Verifikasi dan Persetujuan',
                        'menu_permission' => Permission::ApprovalsAccess->value,
                        'permissions' => [
                            Permission::ApprovalsAccess->value,
                            Permission::DocumentsVerify->value,
                            Permission::VerificationApprove->value,
                            Permission::VerificationReject->value,
                            Permission::VerificationRevision->value,
                        ],
                    ],
                    'supervisor-tonnage' => [
                        'label' => 'Rekapitulasi Tonase',
                        'menu_permission' => Permission::ReportsView->value,
                        'permissions' => [
                            Permission::ReportsView->value,
                            Permission::ReportsExport->value,
                        ],
                    ],
                    'supervisor-invoice-report' => [
                        'label' => 'Biaya & invoice',
                        'menu_permission' => Permission::InvoiceReportsView->value,
                        'permissions' => [Permission::InvoiceReportsView->value],
                    ],
                ],
            ],
            Role::Admin => [],
        };
    }

    /**
     * @return array<string, array<string, array{label: string, menu_permission: string, permissions: list<string>}>>
     */
    public static function allGroups(): array
    {
        $groups = [];

        foreach ([Role::Operational, Role::Weighing, Role::Supervisor] as $role) {
            $groups[$role->value] = self::groupsForRole($role);
        }

        return $groups;
    }

    /**
     * @return list<string>
     */
    public static function moduleKeysForRole(Role $role): array
    {
        $moduleKeys = [];

        foreach (self::groupsForRole($role) as $group) {
            array_push($moduleKeys, ...array_keys($group));
        }

        return $moduleKeys;
    }

    /**
     * @return list<string>
     */
    public static function allModuleKeys(): array
    {
        return array_merge(
            self::moduleKeysForRole(Role::Operational),
            self::moduleKeysForRole(Role::Weighing),
            self::moduleKeysForRole(Role::Supervisor),
        );
    }

    /**
     * @param list<string> $moduleKeys
     * @return list<string>
     */
    public static function permissionKeysForModules(Role $role, array $moduleKeys): array
    {
        $selectedModules = array_fill_keys($moduleKeys, true);
        $permissionKeys = [
            Permission::DashboardView->value,
            Permission::ProfileView->value,
        ];

        foreach (self::groupsForRole($role) as $group) {
            foreach ($group as $moduleKey => $module) {
                if (isset($selectedModules[$moduleKey])) {
                    array_push($permissionKeys, ...$module['permissions']);
                }
            }
        }

        return array_values(array_unique($permissionKeys));
    }

    /**
     * @param list<string> $permissionKeys
     * @return list<string>
     */
    public static function moduleKeysForPermissions(Role $role, array $permissionKeys): array
    {
        $selectedPermissions = array_fill_keys($permissionKeys, true);
        $moduleKeys = [];

        foreach (self::groupsForRole($role) as $group) {
            foreach ($group as $moduleKey => $module) {
                if (isset($selectedPermissions[$module['menu_permission']])) {
                    $moduleKeys[] = $moduleKey;
                }
            }
        }

        return $moduleKeys;
    }
}
