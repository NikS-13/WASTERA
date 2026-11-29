@extends('guest_public.layouts.guest')

@section('title', 'Panduan Pengelolaan Limbah')

@section('content')
    <section class="page-hero" data-public-preview-section="hero"><div class="container">
        <div class="breadcrumb"><a href="{{ route('guest.home') }}">Beranda</a><span>/</span> Panduan Pengelolaan</div>
        <div class="page-hero-grid"><div><div class="eyebrow"><span class="status-dot"></span> {{ $pageContent['hero']['eyebrow'] }}</div><h1>{{ $pageContent['hero']['headline_before'] }} <em>{{ $pageContent['hero']['headline_emphasis'] }}</em></h1></div><p>{{ $pageContent['hero']['description'] }}</p></div>
    </div></section>
    <section class="section" data-public-content-collection="guide"><div class="container">
        <ol class="management-timeline" data-public-content-list="guide">
            @foreach ($materials as $material)
                <li data-public-content-id="{{ $material->id }}" data-public-content-sort-order="{{ $material->sort_order }}"><span>{{ $material->category }}</span><div><h2>{{ $material->title }}</h2><p>{{ $material->summary }}</p></div></li>
            @endforeach
        </ol>
        <div class="education-disclaimer" data-public-preview-section="disclaimer"><strong>Catatan penting:</strong> {{ $pageContent['disclaimer']['body'] }}</div>
        <div class="education-inline-links" data-public-preview-section="closing"><a class="button button-primary" href="{{ route('guest.flow') }}">{{ $pageContent['closing']['flow_label'] }}</a><a class="button button-secondary" href="{{ route('guest.regulations') }}">{{ $pageContent['closing']['regulations_label'] }}</a></div>
    </div></section>
@endsection
