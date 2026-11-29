@extends('layouts.workspace')

@section('title', 'Detail Pengajuan Data Referensi')
@section('breadcrumb', 'PENGAJUAN DATA REFERENSI / DETAIL')

@section('content')
    <div class="internal-page-heading">
        <div>
            <span class="internal-eyebrow">RIWAYAT PENGAJUAN</span>
            <h1>{{ $proposal->typeLabel() }} {{ $proposal->categoryLabel() }}</h1>
            <p>Dikirim {{ $proposal->submitted_at->format('d-m-Y H:i') }} · {{ $proposal->statusLabel() }}</p>
        </div>
        <a class="internal-button internal-button-secondary" href="{{ route('operasional.master-data-proposals.index') }}">Kembali</a>
    </div>
    <section class="internal-panel internal-proposal-detail">
        <h2>Data yang diajukan</h2>
        <dl>
            @foreach ($proposal->proposed_data as $field => $value)
                <div><dt>{{ str($field)->replace('_', ' ')->title() }}</dt><dd>{{ is_scalar($value) ? ($value === '' ? '—' : $value) : json_encode($value) }}</dd></div>
            @endforeach
            <div><dt>Alasan</dt><dd>{{ $proposal->reason }}</dd></div>
            @if ($proposal->decision_reason)
                <div><dt>Catatan Administrator</dt><dd>{{ $proposal->decision_reason }}</dd></div>
            @endif
            @if ($proposal->reviewed_at)
                <div><dt>Diputuskan</dt><dd>{{ $proposal->reviewed_at->format('d-m-Y H:i') }} · {{ $proposal->reviewer?->name ?? 'Administrator' }}</dd></div>
            @endif
        </dl>
    </section>
@endsection
