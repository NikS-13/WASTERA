@php
    $guideKey = \App\Support\UserGuide::contextFor(request());
    $pageDefinitions = config('user-guide.pages', []);
    $guide = $pageDefinitions[$guideKey] ?? $pageDefinitions['profile'];
    $viewer = auth()->user();
    $centerUrl = $viewer === null
        ? route('guest.help.center')
        : ($viewer->role->value === 'admin' ? route('admin.help.center') : route('help.center'));
@endphp

<button
    class="user-guide-trigger"
    type="button"
    data-open-user-guide
    aria-haspopup="dialog"
    aria-controls="user-guide-dialog"
>
    <span class="user-guide-pixel-question" aria-hidden="true">?</span> Panduan
</button>

<dialog class="user-guide-dialog" id="user-guide-dialog" data-user-guide-dialog aria-labelledby="user-guide-title">
    <section class="user-guide-panel">
        <header class="user-guide-header">
            <div>
                <span class="user-guide-eyebrow">PANDUAN WASTERA</span>
                <h2 id="user-guide-title">{{ $guide['title'] }}</h2>
            </div>
            <button type="button" class="user-guide-close" data-close-user-guide aria-label="Tutup panduan">
                <svg viewBox="0 0 8 9" width="16" height="18" shape-rendering="crispEdges" class="user-guide-pixel-close" aria-hidden="true">
                    <path d="M1 1L3 3L4 4L5 3L7 1M7 7L5 5L4 4L3 5L1 7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="square"></path>
                </svg>
            </button>
        </header>
        <div class="user-guide-body">
            <p>{{ $guide['function'] }}</p>
            @if (isset($guide['users']))
                <p class="user-guide-meta"><strong>Pengguna:</strong> {{ $guide['users'] }}</p>
            @endif
            @if (isset($guide['when']))
                <p class="user-guide-meta"><strong>Digunakan:</strong> {{ $guide['when'] }}</p>
            @endif

            @foreach (['steps' => 'Cara menggunakan', 'fields' => 'Kolom yang perlu diketahui', 'buttons' => 'Fungsi tombol', 'statuses' => 'Arti status'] as $key => $heading)
                @if (! empty($guide[$key]))
                    <section class="user-guide-section">
                        <h3>{{ $heading }}</h3>
                        @if ($key === 'steps')
                            <ol>
                                @foreach ($guide[$key] as $step)
                                    <li>{{ $step }}</li>
                                @endforeach
                            </ol>
                        @else
                            <dl>
                                @foreach ($guide[$key] as $item)
                                    @if (! isset($item['permission']) || ($viewer !== null && $viewer->hasPermission($item['permission'])))
                                        <div>
                                            <dt>{{ $item['name'] ?? $item['label'] }}</dt>
                                            <dd>{{ $item['description'] }}</dd>
                                        </div>
                                    @endif
                                @endforeach
                            </dl>
                        @endif
                    </section>
                @endif
            @endforeach

            @if (! empty($guide['tips']))
                <section class="user-guide-note">
                    <h3>Perlu diingat</h3>
                    <ul>
                        @foreach ($guide['tips'] as $tip)
                            <li>{{ $tip }}</li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
        <footer class="user-guide-footer">
            <a class="user-guide-link" href="{{ $centerUrl }}">Buka Panduan Penggunaan WASTERA</a>
            <button type="button" class="user-guide-dismiss" data-close-user-guide>Kembali bekerja</button>
        </footer>
    </section>
</dialog>
