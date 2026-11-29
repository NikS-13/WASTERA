@extends($routePrefix === 'admin.master-data' ? 'layouts.admin' : 'layouts.workspace')

@section('title', ($record->exists ? 'Edit ' : 'Tambah ').$definition['label'])
@section('breadcrumb', 'MASTER DATA / '.mb_strtoupper($definition['label']))

@section('content')
    <div class="internal-page-heading">
        <div><span class="internal-eyebrow">MASTER DATA</span><h1>{{ $record->exists ? 'Edit ' : 'Tambah ' }}{{ $definition['label'] }}</h1><p>Isi data yang tersedia. Informasi yang belum diberikan perusahaan tidak diasumsikan.</p></div>
        <a class="internal-button internal-button-secondary" href="{{ route($routePrefix.'.index', $resource) }}">Kembali</a>
    </div>
    <section class="internal-panel internal-form-panel">
        @include('workspace.master-data._form-fields', [
            'resource' => $resource,
            'definition' => $definition,
            'routePrefix' => $routePrefix,
            'record' => $record,
            'fieldIdPrefix' => 'field',
            'isModalForm' => false,
        ])
    </section>
@endsection
