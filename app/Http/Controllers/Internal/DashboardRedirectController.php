<?php

namespace App\Http\Controllers\Internal;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DashboardRedirectController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        return match ($request->user()->role) {
            Role::Admin => redirect()->route('admin.dashboard'),
            Role::Operational => redirect()->route('operasional.dashboard'),
            Role::Weighing => redirect()->route('timbang.dashboard'),
            Role::Supervisor => redirect()->route('supervisor.dashboard'),
        };
    }
}
