<?php

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Models\PublicContactMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PublicContactMessageController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:254'],
            'subject' => ['required', 'string', Rule::in([
                'Informasi sistem',
                'Informasi pengangkutan limbah',
                'Masukan dan saran',
                'Lainnya',
            ])],
            'message' => ['required', 'string', 'max:5000'],
        ]);

        PublicContactMessage::query()->create($validated);

        return redirect()
            ->route('guest.contact')
            ->with('status', 'Pesan Anda berhasil dikirim dan tersimpan untuk ditinjau Admin.');
    }
}
