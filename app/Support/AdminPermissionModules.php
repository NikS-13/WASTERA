<?php

namespace App\Support;

use App\Enums\Permission;

final class AdminPermissionModules
{
    /**
     * @var array<string, array<string, array{label: string, permissions: list<string>}>>
     */
    private const GROUPS = [
        'PANEL ADMIN' => [
            'digital-education' => [
                'label' => 'Kelola Digitalisasi & Edukasi',
                'permissions' => [Permission::DigitalEducationManage->value],
            ],
            'public-pages' => [
                'label' => 'Kelola Halaman Publik',
                'permissions' => [Permission::PublicPagesManage->value],
            ],
        ],
        'MASTER DATA' => [
            'vendors' => [
                'label' => 'Vendor',
                'permissions' => [Permission::VendorsManage->value],
            ],
            'waste-types' => [
                'label' => 'Barang/Material',
                'permissions' => [Permission::WasteTypesManage->value],
            ],
            'vehicles' => [
                'label' => 'Kendaraan dan Sopir',
                'permissions' => [Permission::VehiclesManage->value],
            ],
            'locations' => [
                'label' => 'Perusahaan, Lokasi, dan Gudang',
                'permissions' => [Permission::LocationsManage->value],
            ],
            'vendor-rates' => [
                'label' => 'Tarif Vendor',
                'permissions' => [Permission::VendorRatesManage->value],
            ],
            'proposals' => [
                'label' => 'Pengajuan',
                'permissions' => [Permission::MasterDataProposalsReview->value],
            ],
        ],
        'MANAJEMEN PENGGUNA & HAK AKSES' => [
            'admins' => [
                'label' => 'Kelola Admin',
                'permissions' => [Permission::AdminsManage->value],
            ],
            'users' => [
                'label' => 'Kelola Pengguna',
                'permissions' => [
                    Permission::UsersView->value,
                    Permission::UsersCreate->value,
                    Permission::UsersUpdate->value,
                    Permission::UsersDeactivate->value,
                ],
            ],
            'roles' => [
                'label' => 'Hak Akses',
                'permissions' => [
                    Permission::RolesView->value,
                    Permission::RolesManage->value,
                ],
            ],
            'activity' => [
                'label' => 'Riwayat Aktivitas',
                'permissions' => [Permission::ActivityView->value],
            ],
        ],
    ];

    /**
     * @return array<string, array<string, array{label: string, permissions: list<string>}>>
     */
    public static function groups(): array
    {
        return self::GROUPS;
    }

    /**
     * @return list<string>
     */
    public static function moduleKeys(): array
    {
        return array_merge(...array_map(
            static fn (array $group): array => array_keys($group),
            array_values(self::GROUPS),
        ));
    }

    /**
     * @param  list<string>  $moduleKeys
     * @return list<string>
     */
    public static function permissionKeysFor(array $moduleKeys): array
    {
        $selectedModules = array_fill_keys($moduleKeys, true);
        $permissionKeys = [
            Permission::DashboardView->value,
            Permission::ProfileView->value,
        ];

        foreach (self::GROUPS as $group) {
            foreach ($group as $moduleKey => $module) {
                if (isset($selectedModules[$moduleKey])) {
                    array_push($permissionKeys, ...$module['permissions']);
                }
            }
        }

        return array_values(array_unique($permissionKeys));
    }

    /**
     * @param  list<string>  $permissionKeys
     * @return list<string>
     */
    public static function modulesForPermissionKeys(array $permissionKeys): array
    {
        $selectedPermissions = array_fill_keys($permissionKeys, true);
        $modules = [];

        foreach (self::GROUPS as $group) {
            foreach ($group as $moduleKey => $module) {
                if (array_diff($module['permissions'], array_keys($selectedPermissions)) === []) {
                    $modules[] = $moduleKey;
                }
            }
        }

        return $modules;
    }

    /**
     * @param  list<string>  $moduleKeys
     * @return list<string>
     */
    public static function labelsFor(array $moduleKeys): array
    {
        $selectedModules = array_fill_keys($moduleKeys, true);
        $labels = [];

        foreach (self::GROUPS as $group) {
            foreach ($group as $moduleKey => $module) {
                if (isset($selectedModules[$moduleKey])) {
                    $labels[] = $module['label'];
                }
            }
        }

        return $labels;
    }

    public static function permissionForMasterDataResource(string $resource): ?string
    {
        return match ($resource) {
            'vendors' => Permission::VendorsManage->value,
            'waste-types' => Permission::WasteTypesManage->value,
            'vehicles', 'drivers' => Permission::VehiclesManage->value,
            'locations', 'companies', 'warehouses' => Permission::LocationsManage->value,
            'vendor-rates' => Permission::VendorRatesManage->value,
            default => null,
        };
    }

    /**
     * @return array<string, list<string>>
     */
    public static function legacyPermissionSplits(): array
    {
        return [
            Permission::SettingsManage->value => [
                Permission::DigitalEducationManage->value,
                Permission::PublicPagesManage->value,
            ],
            Permission::MasterDataManage->value => [
                Permission::VendorsManage->value,
                Permission::WasteTypesManage->value,
                Permission::VehiclesManage->value,
                Permission::LocationsManage->value,
                Permission::VendorRatesManage->value,
            ],
        ];
    }
}
