@extends($layout)

@section('title', 'Riwayat Aktivitas')
@section('breadcrumb', 'RIWAYAT AKTIVITAS')

@section('content')
    <div class="internal-page-heading">
        <div><span class="internal-eyebrow">RIWAYAT</span><h1>Riwayat aktivitas</h1><p>Lihat siapa yang melakukan perubahan, kapan dilakukan, dan ringkasan kegiatannya.</p></div>
    </div>
    <section class="internal-panel">
        <form class="internal-filter" method="GET" action="{{ auth()->user()->role === \App\Enums\Role::Admin ? route('admin.activities.index') : route('activities.index') }}">
            <label class="sr-only" for="activity-search">Cari aktivitas atau pengguna</label>
            <input id="activity-search" name="q" type="search" value="{{ request('q') }}" placeholder="Cari nama pengguna atau aktivitas">
            <button class="internal-button internal-button-secondary" type="submit">Cari</button>
        </form>
        <div class="internal-table-wrap">
            <table class="internal-table">
                <thead><tr><th>Waktu</th><th>Aktivitas</th><th>Pengguna</th><th>Rincian</th></tr></thead>
                <tbody>
                    @forelse ($activities as $activity)
                        <tr>
                            <td data-label="Waktu">{{ $activity->created_at->timezone('Asia/Jakarta')->format('d M Y, H:i:s') }} WIB</td>
                            <td data-label="Aktivitas"><strong>{{ $activity->display_event }}</strong></td>
                            <td data-label="Pengguna">{{ $activity->user?->name ?? 'Sistem' }}</td>
                            <td data-label="Rincian">
                                @if ($activity->summary_items !== [])
                                    <ul class="internal-activity-summary">
                                        @foreach ($activity->summary_items as $item)
                                            <li>{{ $item }}</li>
                                        @endforeach
                                    </ul>
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td class="internal-table-empty" colspan="4">Belum ada aktivitas yang cocok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="internal-pagination">{{ $activities->links() }}</div>
    </section>
@endsection
