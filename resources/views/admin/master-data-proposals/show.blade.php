@extends('layouts.admin')

@section('title', 'Tinjau Pengajuan Data')
@section('breadcrumb', 'MASTER DATA / TINJAU PENGAJUAN')

@section('content')
    <div class="internal-page-heading">
        <div>
            <span class="internal-eyebrow">PENGAJUAN #{{ $proposal->id }}</span>
            <h1>{{ $proposal->typeLabel() }} {{ $proposal->categoryLabel() }}</h1>
            <p>Oleh {{ $proposal->submitter?->name ?? 'Akun dihapus' }} · {{ $proposal->submitted_at->format('d-m-Y H:i') }} · {{ $proposal->statusLabel() }}</p>
        </div>
        <a class="internal-button internal-button-secondary" href="{{ route('admin.master-data-proposals.index') }}">Kembali ke daftar</a>
    </div>
    <section class="internal-panel internal-proposal-detail">
        <h2>Data yang diajukan</h2>
        <dl>
            @if ($proposal->type === 'update')
                <div><dt>ID data Master Data</dt><dd>{{ $proposal->target_id }}</dd></div>
            @endif
            @foreach ($proposal->proposed_data as $field => $value)
                <div><dt>{{ str($field)->replace('_', ' ')->title() }}</dt><dd>{{ is_scalar($value) ? ($value === '' ? '—' : $value) : json_encode($value) }}</dd></div>
            @endforeach
            <div><dt>Alasan pengajuan</dt><dd>{{ $proposal->reason }}</dd></div>
            @if ($proposal->decision_reason)
                <div><dt>Catatan keputusan</dt><dd>{{ $proposal->decision_reason }}</dd></div>
            @endif
            @if ($proposal->processed_at)
                <div><dt>Diproses</dt><dd>{{ $proposal->processed_at->format('d-m-Y H:i') }} · {{ $proposal->processed_resource }} #{{ $proposal->processed_record_id }}</dd></div>
            @endif
        </dl>

        @if ($proposal->status === 'pending')
            <div class="internal-proposal-actions">
                <form method="POST" action="{{ route('admin.master-data-proposals.approve', $proposal) }}">
                    @csrf
                    @method('PATCH')
                    <label for="decision-reason-approve">Catatan persetujuan (opsional)</label>
                    <textarea id="decision-reason-approve" name="decision_reason" rows="2" maxlength="2000"></textarea>
                    <button class="internal-button" type="submit">Setujui pengajuan</button>
                </form>
                <form method="POST" action="{{ route('admin.master-data-proposals.reject', $proposal) }}">
                    @csrf
                    @method('PATCH')
                    <label for="decision-reason-reject">Alasan penolakan (wajib)</label>
                    <textarea id="decision-reason-reject" name="decision_reason" rows="3" minlength="5" maxlength="2000" required></textarea>
                    <button class="internal-button internal-button-danger" type="submit">Tolak pengajuan</button>
                </form>
            </div>
        @elseif ($proposal->status === 'approved' && $proposal->processed_at === null)
            <form method="POST" action="{{ route('admin.master-data-proposals.process', $proposal) }}" data-confirm="Terapkan pengajuan ini ke Master Data?">
                @csrf
                <button class="internal-button" type="submit">Proses ke Master Data</button>
            </form>
        @endif
    </section>
@endsection
