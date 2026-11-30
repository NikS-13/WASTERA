@extends('layouts.workspace')

@section('title', $document ? 'Ganti Dokumen Pendukung' : 'Unggah Dokumen Pendukung')
@section('breadcrumb', 'PENGANGKUTAN / DOKUMEN')

@section('content')
    <div class="internal-page-heading"><div><span class="internal-eyebrow">DOKUMEN PENDUKUNG PENGANGKUTAN</span><h1>{{ $document ? 'Ganti dokumen pendukung' : 'Unggah dokumen pendukung' }}</h1><p>{{ $transaction->transaction_number }} · Berkas disimpan di penyimpanan privat dan versi lama dipertahankan.</p></div><a class="internal-button internal-button-secondary" href="{{ route('transactions.show', $transaction) }}">Kembali</a></div>
    <section class="internal-panel internal-form-panel">
        <form method="POST" action="{{ $document ? route('transactions.documents.replace', [$transaction, $document]) : route('transactions.documents.store', $transaction) }}" enctype="multipart/form-data">
            @csrf
            <div class="internal-form-grid">
                @if ($document)
                    <div class="internal-field"><strong>Jenis dokumen</strong><span>{{ $document->document_type }}</span><small class="internal-field-help">Mengganti {{ $document->original_name }}. Berkas saat ini tidak akan dihapus.</small></div>
                @else
                    <div class="internal-field"><label for="document-type">Jenis/nama dokumen pendukung</label><input id="document-type" name="document_type" type="text" maxlength="100" value="{{ old('document_type') }}" placeholder="Contoh: bukti pendukung pengangkutan" required><small class="internal-field-help">Tuliskan nama dokumen pendukung sebagaimana tercantum pada berkas.</small>@error('document_type')<small class="internal-field-error">{{ $message }}</small>@enderror</div>
                @endif
                <div class="internal-field"><label for="document-file">Berkas (PDF/JPG/PNG/WebP, maks. 10 MB)</label><input id="document-file" name="document" type="file" accept=".pdf,.jpg,.jpeg,.png,.webp" required><small class="internal-field-help">Unggah berkas transaksi ini dengan format yang diizinkan, maksimal 10 MB.</small>@error('document')<small class="internal-field-error">{{ $message }}</small>@enderror</div>
            </div>
            @unless ($document)
                <p class="internal-field-help">PDF Surat Jalan diterbitkan otomatis oleh sistem dan tidak perlu diunggah. Gunakan formulir ini hanya untuk dokumen pendukung lain.</p>
            @endunless
            <div class="internal-form-actions"><button class="internal-button" type="submit">{{ $document ? 'Simpan versi pengganti' : 'Simpan dokumen pendukung' }}</button></div>
        </form>
    </section>
@endsection
