@extends($routePrefix === 'admin.master-data' ? 'layouts.admin' : 'layouts.workspace')

@section('title', $definition['label'])
@section('breadcrumb', 'MASTER DATA / '.mb_strtoupper($definition['label']))

@section('content')
    <div class="internal-page-heading">
        <div><span class="internal-eyebrow">MASTER DATA</span><h1>{{ $definition['label'] }}</h1><p>Data aktif maupun arsip dapat ditinjau. Data yang sudah dipakai tidak dihapus dari sistem.</p></div>
        @if ($resource === 'vendors')
            <a class="internal-button" href="{{ route($routePrefix.'.create', $resource) }}" data-open-internal-form data-inline-form-dialog="vendor-create-dialog" data-modal-title="Tambah vendor" aria-haspopup="dialog">Tambah vendor</a>
        @else
            <a class="internal-button" href="{{ route($routePrefix.'.create', $resource) }}" data-open-internal-form data-modal-title="Tambah {{ mb_strtolower($definition['label']) }}">Tambah {{ mb_strtolower($definition['label']) }}</a>
        @endif
    </div>

    <section class="internal-panel">
        <form class="internal-filter" method="GET" action="{{ route($routePrefix.'.index', $resource) }}">
            <label class="sr-only" for="master-search">Cari {{ mb_strtolower($definition['label']) }}</label>
            <input id="master-search" name="q" type="search" value="{{ request('q') }}" placeholder="Cari {{ mb_strtolower($definition['label']) }}">
            <label class="sr-only" for="master-status">Filter status</label>
            <select id="master-status" name="status">
                <option value="">Semua status</option>
                <option value="active" @selected(request('status') === 'active')>Aktif</option>
                <option value="inactive" @selected(request('status') === 'inactive')>Nonaktif</option>
            </select>
            <button class="internal-button internal-button-secondary" type="submit">Terapkan</button>
        </form>
        <div class="internal-table-wrap">
            <table class="internal-table">
                <thead>
                    <tr>
                        @foreach ($definition['columns'] as $label)
                            <th>{{ $label }}</th>
                        @endforeach
                        <th>Status</th><th class="internal-actions-heading">Tindakan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($records as $record)
                        <tr>
                            @foreach ($definition['columns'] as $column => $label)
                                    <td data-label="{{ $label }}">
                                        @if ($resource === 'vendors' && $column === 'xendit_account_number')
                                            @php($legacyAccountNumber = $record->xenditAccountNumberData())
                                            @if ($legacyAccountNumber['status'] === 'unreadable')
                                                <span class="internal-status-pill is-failed">Tidak dapat dibaca · perlu diperbarui</span>
                                            @elseif ($legacyAccountNumber['value'] !== null)
                                                •••• {{ substr($legacyAccountNumber['value'], -4) }}
                                            @else
                                                Belum tercatat
                                            @endif
                                        @else
                                            {{ data_get($record, $column) ?: '—' }}
                                        @endif
                                    </td>
                            @endforeach
                            <td data-label="Status"><span @class(['internal-status-pill', 'is-active' => $record->is_active, 'is-inactive' => ! $record->is_active])>{{ $record->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                            <td data-label="Tindakan">
                                <div class="internal-action-group">
                                    @if ($resource === 'vendors')
                                        <a class="internal-table-link" href="{{ route($routePrefix.'.edit', [$resource, $record->id]) }}" data-open-internal-form data-inline-form-dialog="vendor-edit-{{ $record->id }}-dialog" data-modal-title="Edit vendor" aria-haspopup="dialog">Edit</a>
                                    @else
                                        <a class="internal-table-link" href="{{ route($routePrefix.'.edit', [$resource, $record->id]) }}" data-open-internal-form data-modal-title="Edit {{ mb_strtolower($definition['label']) }}">Edit</a>
                                    @endif
                                    <form method="POST" action="{{ route($routePrefix.'.status', [$resource, $record->id]) }}" data-confirm="{{ $record->is_active ? 'Arsipkan data ini?' : 'Aktifkan kembali data ini?' }}" data-async-internal-action="1">
                                        @csrf
                                        @method('PATCH')
                                        <button class="internal-table-link" type="submit">{{ $record->is_active ? 'Arsipkan' : 'Aktifkan' }}</button>
                                    </form>
                                    <form method="POST" action="{{ route($routePrefix.'.destroy', [$resource, $record->id]) }}" data-confirm="Hapus data ini secara permanen? Data yang telah dipakai dalam transaksi harus diarsipkan." data-async-internal-action="1">
                                        @csrf
                                        @method('DELETE')
                                        <button class="internal-table-link" type="submit">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="internal-table-empty" colspan="{{ count($definition['columns']) + 2 }}">Belum ada data {{ mb_strtolower($definition['label']) }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="internal-pagination">{{ $records->links() }}</div>
    </section>

    @if ($resource === 'vendors')
        <dialog class="internal-modal internal-master-data-modal" id="vendor-create-dialog" data-vendor-form-dialog aria-labelledby="vendor-create-title" @if (old('master_data_form_context') === 'create') data-open-vendor-form-on-load @endif>
            <div class="internal-modal-shell">
                <div class="internal-modal-heading">
                    <div><span class="internal-eyebrow">MASTER DATA</span><h2 id="vendor-create-title">Tambah vendor</h2></div>
                    <button class="internal-modal-close" type="button" aria-label="Tutup formulir" data-close-dialog>&times;</button>
                </div>
                @include('workspace.master-data._form-fields', [
                    'resource' => $resource,
                    'definition' => $definition,
                    'routePrefix' => $routePrefix,
                    'record' => $createRecord,
                    'fieldIdPrefix' => 'vendor-create-field',
                    'isModalForm' => true,
                ])
            </div>
        </dialog>

        @foreach ($records as $record)
            <dialog class="internal-modal internal-master-data-modal" id="vendor-edit-{{ $record->id }}-dialog" data-vendor-form-dialog aria-labelledby="vendor-edit-{{ $record->id }}-title" @if (old('master_data_form_context') === 'edit' && (string) old('master_data_form_record_id') === (string) $record->getKey()) data-open-vendor-form-on-load @endif>
                <div class="internal-modal-shell">
                    <div class="internal-modal-heading">
                        <div><span class="internal-eyebrow">MASTER DATA</span><h2 id="vendor-edit-{{ $record->id }}-title">Edit vendor</h2></div>
                        <button class="internal-modal-close" type="button" aria-label="Tutup formulir" data-close-dialog>&times;</button>
                    </div>
                    @include('workspace.master-data._form-fields', [
                        'resource' => $resource,
                        'definition' => $definition,
                        'routePrefix' => $routePrefix,
                        'record' => $record,
                        'fieldIdPrefix' => 'vendor-edit-'.$record->id.'-field',
                        'isModalForm' => true,
                    ])
                </div>
            </dialog>
        @endforeach
    @endif
@endsection
