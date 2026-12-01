<section class="internal-panel internal-section-gap transport-progress">
    <div class="internal-panel-heading">
        <div>
            <span class="internal-eyebrow">LINIMASA TRANSAKSI</span>
            <h2>Progress Pengangkutan</h2>
        </div>
        <span class="internal-field-help">Status diperbarui dari aktivitas yang tersimpan.</span>
    </div>
    <ol class="transport-progress-list">
        @foreach ($progressTimeline as $stage)
            <li class="transport-progress-item is-{{ $stage['status'] }}">
                <span class="transport-progress-marker" aria-hidden="true">{{ $stage['number'] }}</span>
                <article class="transport-progress-card">
                    <div class="transport-progress-heading">
                        <h3>{{ $stage['title'] }}</h3>
                        <span class="transport-progress-status">{{ match ($stage['status']) {
                            'completed' => 'Selesai',
                            'active' => 'Sedang berlangsung',
                            'waiting' => 'Menunggu aktivitas',
                            'issue' => 'Kendala / tidak dilanjutkan',
                            'not-required' => 'Tidak diwajibkan',
                            default => 'Belum dimulai',
                        } }}</span>
                    </div>
                    <p>{{ $stage['description'] }}</p>
                    <ul>
                        @foreach ($stage['details'] as $detail)
                            <li>{{ $detail }}</li>
                        @endforeach
                    </ul>
                    @if (! empty($stage['action_url']))
                        <a class="internal-button internal-button-secondary" href="{{ $stage['action_url'] }}" target="_blank" rel="noopener">
                            {{ $stage['action_label'] }}
                        </a>
                    @endif
                    <div class="transport-progress-meta">
                        <span>{{ $stage['occurred_at'] ? $stage['occurred_at']->timezone('Asia/Jakarta')->format('d M Y, H:i').' WIB' : 'Waktu belum tercatat' }}</span>
                        <span>{{ $stage['actor'] ? 'Oleh '.$stage['actor'] : 'Petugas belum tercatat' }}</span>
                    </div>
                </article>
            </li>
        @endforeach
    </ol>
</section>
