@extends($isGuest ? 'guest_public.layouts.guest' : (auth()->user()->role->value === 'admin' ? 'layouts.admin' : 'layouts.workspace'))

@section('title', 'Panduan Penggunaan WASTERA')
@section('breadcrumb', 'PANDUAN PENGGUNAAN')

@section('content')
    <section class="{{ $isGuest ? 'container user-guide-page user-guide-public' : 'user-guide-page' }}">
        <div class="user-guide-page-heading">
            <span class="user-guide-eyebrow">PUSAT BANTUAN</span>
            <h1>Panduan Penggunaan WASTERA</h1>
            <p>Langkah praktis untuk memahami menu, mengisi formulir, dan mengikuti alur sesuai akses Anda.</p>
            @if (! $isGuest)
                <span class="user-guide-role">Panduan untuk {{ auth()->user()->role->label() }} · bagian dibatasi sesuai permission akun</span>
            @else
                <span class="user-guide-role">Informasi publik · tidak memuat data transaksi atau dokumen internal</span>
            @endif
        </div>

        @unless ($isGuest)
            <section class="user-guide-card user-guide-workflow">
                <div class="user-guide-card-heading">
                    <span class="user-guide-eyebrow">ALUR UTAMA</span>
                    <h2>Dari jadwal sampai rekapitulasi</h2>
                    <p>Setiap tahap dikerjakan oleh aktor yang berwenang. Urutan operasional lapangan perlu mengikuti SOP perusahaan yang disahkan.</p>
                </div>
                <ol class="user-guide-timeline">
                    @foreach (config('user-guide.workflow') as $step)
                        <li>
                            <span class="user-guide-timeline-actor">{{ $step['actor'] }} · {{ $step['menu'] }}</span>
                            <p>{{ $step['step'] }}</p>
                        </li>
                    @endforeach
                </ol>
                <div class="user-guide-note user-guide-sop-note">
                    <strong>Catatan konfirmasi SOP</strong>
                    <p>Aplikasi tidak menetapkan jenis dokumen wajib, satuan berat, toleransi selisih, atau prosedur lapangan. Gunakan ketentuan resmi perusahaan untuk hal tersebut.</p>
                </div>
            </section>

            <section class="user-guide-card" aria-labelledby="role-guide-heading">
                <div class="user-guide-card-heading">
                    <span class="user-guide-eyebrow">MENU SESUAI AKSES</span>
                    <h2 id="role-guide-heading">Panduan menu Anda</h2>
                </div>
                <div class="user-guide-page-grid">
                    @forelse ($pages as $page)
                        <article class="user-guide-page-card">
                            <h3>{{ $page['title'] ?? 'Informasi menu' }}</h3>
                            <p>{{ $page['function'] ?? $page['description'] }}</p>
                            @if (isset($page['steps']))
                                <details>
                                    <summary>Lihat cara penggunaan</summary>
                                    <ol>
                                        @foreach ($page['steps'] as $step)
                                            <li>{{ $step }}</li>
                                        @endforeach
                                    </ol>
                                </details>
                            @endif
                        </article>
                    @empty
                        <p>Belum ada panduan menu yang dapat ditampilkan untuk akses akun ini.</p>
                    @endforelse
                </div>
            </section>
        @else
            <section class="user-guide-card">
                <div class="user-guide-card-heading">
                    <span class="user-guide-eyebrow">INFORMASI PUBLIK</span>
                    <h2>Mengenal WASTERA</h2>
                    <p>WASTERA membantu pencatatan proses pengangkutan dan rekapitulasi tonase limbah B3 dan Non-B3. Halaman publik memberi gambaran umum dan tidak menampilkan data operasional.</p>
                </div>
                <div class="user-guide-page-grid">
                    @foreach ($pages as $page)
                        <article class="user-guide-page-card">
                            <h3>{{ $page['title'] }}</h3>
                            <p>{{ $page['function'] }}</p>
                            <ol>
                                @foreach ($page['steps'] ?? [] as $step)
                                    <li>{{ $step }}</li>
                                @endforeach
                            </ol>
                        </article>
                    @endforeach
                </div>
                <a class="user-guide-link" href="{{ route('guest.login') }}">Masuk untuk pengguna terdaftar</a>
            </section>
        @endunless

        <section class="user-guide-card" aria-labelledby="glossary-heading">
            <div class="user-guide-card-heading">
                <span class="user-guide-eyebrow">KAMUS ISTILAH</span>
                <h2 id="glossary-heading">Kamus Istilah WASTERA</h2>
                <p>Arti istilah yang sering muncul pada halaman dan laporan.</p>
            </div>
            <label class="user-guide-search-label" for="user-guide-search">Cari istilah</label>
            <input id="user-guide-search" class="user-guide-search" type="search" placeholder="Contoh: Tara, Invoice, Revisi..." autocomplete="off" data-glossary-search>
            <p class="user-guide-search-status" data-glossary-status role="status" aria-live="polite"></p>
            <dl class="user-guide-glossary" data-glossary-list>
                @foreach (config('user-guide.glossary') as $term)
                    <div data-glossary-term>
                        <dt>{{ $term['term'] }}</dt>
                        <dd>{{ $term['description'] }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    </section>
@endsection
