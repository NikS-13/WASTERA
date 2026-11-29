<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Support\UserGuide;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserGuideController extends Controller
{
    public function internal(Request $request): View
    {
        return view('help.index', [
            'pages' => UserGuide::actorPages($request->user()),
            'isGuest' => false,
        ]);
    }

    public function guest(): View
    {
        return view('help.index', [
            'pages' => UserGuide::guestPages(),
            'isGuest' => true,
        ]);
    }
}
