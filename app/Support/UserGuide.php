<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

class UserGuide
{
    public static function contextFor(Request $request): string
    {
        $routeName = $request->route()?->getName() ?? '';

        if (str_starts_with($routeName, 'guest.')) {
            return match ($routeName) {
                'guest.home' => 'guest.home',
                'guest.transport' => 'guest.transport',
                'guest.recap' => 'guest.recap',
                'guest.flow' => 'guest.flow',
                'guest.waste-info' => 'guest.waste-info',
                'guest.contact' => 'guest.contact',
                'guest.digitalization' => 'guest.digitalization',
                'guest.education' => 'guest.education',
                'guest.classification' => 'guest.classification',
                'guest.management-guide' => 'guest.management-guide',
                'guest.glossary' => 'guest.glossary',
                'guest.regulations' => 'guest.regulations',
                'guest.tonnage-simulator' => 'guest.tonnage-simulator',
                'guest.quiz' => 'guest.quiz',
                'guest.videos' => 'guest.videos',
                'guest.articles' => 'guest.articles',
                'guest.articles.show' => 'guest.articles',
                default => 'guest.login',
            };
        }

        if (in_array($routeName, ['login.store', 'password.request', 'password.email', 'password.reset', 'password.update'], true)) {
            return 'guest.login';
        }

        if ($routeName === 'guest.help.center') {
            return 'guest.flow';
        }

        if (in_array($routeName, ['help.center', 'admin.help.center'], true)) {
            return 'dashboard-'.($request->user()?->role->value ?? 'operasional');
        }

        if (in_array($routeName, ['dashboard', 'admin.dashboard'], true)) {
            return 'dashboard-'.($request->user()?->role->value ?? 'operasional');
        }

        if (str_starts_with($routeName, 'admin.master-data.')) {
            return self::masterDataContext((string) $request->route('resource'));
        }

        if (str_starts_with($routeName, 'admin.public-content.')) {
            return 'public-content-management';
        }

        if (str_starts_with($routeName, 'operasional.master-data.')) {
            return self::masterDataContext((string) $request->route('resource'));
        }

        if (str_starts_with($routeName, 'admin.users.')) {
            return 'admin-users';
        }

        if (str_starts_with($routeName, 'admin.admins.')) {
            return 'admin-accounts';
        }

        if (str_starts_with($routeName, 'admin.roles.')) {
            return 'admin-roles';
        }

        if (in_array($routeName, ['admin.vendor-invoice-reminders.edit', 'admin.vendor-invoice-reminders.update'], true)) {
            return 'admin-invoice-reminders';
        }

        if (str_contains($routeName, 'activities') || $routeName === 'activities.index') {
            return 'activity-log';
        }

        if (str_contains($routeName, 'master-data.')) {
            return self::masterDataContext((string) $request->route('resource'));
        }

        if (str_starts_with($routeName, 'transactions.documents.')) {
            return 'documents';
        }

        if (str_starts_with($routeName, 'transactions.invoices.')) {
            return 'invoice-form';
        }

        if (in_array($routeName, ['transactions.create', 'transactions.store', 'transactions.edit', 'transactions.update'], true)) {
            return 'transaction-form';
        }

        if (in_array($routeName, ['transactions.index'], true)) {
            return 'transactions-list';
        }

        if (in_array($routeName, ['transactions.show'], true)) {
            return 'transaction-detail';
        }

        if (str_starts_with($routeName, 'weighing.')) {
            return in_array($routeName, ['weighing.create', 'weighing.store'], true) ? 'weighing-form' : 'weighing-queue';
        }

        if (str_starts_with($routeName, 'supervisor.approvals.') || str_starts_with($routeName, 'supervisor.corrections.')) {
            return 'approvals';
        }

        if (str_starts_with($routeName, 'reports.invoices.')) {
            return 'invoice-reports';
        }

        if (str_starts_with($routeName, 'reports.')) {
            return 'tonnage-reports';
        }

        return 'profile';
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function actorPages(User $user): array
    {
        $items = config('user-guide.actors.'.$user->role->value, []);
        $pageDefinitions = config('user-guide.pages', []);
        $pages = [];

        foreach ($items as $item) {
            if (isset($item['permission']) && ! $user->hasPermission($item['permission'])) {
                continue;
            }

            if (isset($item['page'])) {
                $page = $pageDefinitions[$item['page']] ?? null;

                if ($page !== null) {
                    $pages[] = [...$page, 'key' => $item['page']];
                }

                continue;
            }

            $pages[] = $item;
        }

        return $pages;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function guestPages(): array
    {
        $pageDefinitions = config('user-guide.pages', []);
        $keys = [
            'guest.home',
            'guest.transport',
            'guest.recap',
            'guest.flow',
            'guest.waste-info',
            'guest.contact',
            'guest.login',
            'guest.digitalization',
            'guest.education',
            'guest.classification',
            'guest.management-guide',
            'guest.glossary',
            'guest.regulations',
            'guest.tonnage-simulator',
            'guest.quiz',
            'guest.videos',
            'guest.articles',
        ];

        return array_map(
            static fn (string $key): array => [...$pageDefinitions[$key], 'key' => $key],
            $keys,
        );
    }

    private static function masterDataContext(string $resource): string
    {
        return in_array($resource, ['vendors', 'waste-types', 'vehicles', 'locations', 'vendor-rates'], true)
            ? 'master-'.$resource
            : 'profile';
    }
}
