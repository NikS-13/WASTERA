<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function __invoke(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('workspace.profile', [
            'user' => $user,
            'layout' => $request->routeIs('admin.profile.show') ? 'layouts.admin' : 'layouts.workspace',
        ]);
    }
}
