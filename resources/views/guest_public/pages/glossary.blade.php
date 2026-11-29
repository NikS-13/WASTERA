@extends('guest_public.layouts.guest')

@section('title', 'Kamus Istilah Limbah')

@section('content')
    <section class="page-hero" data-public-preview-section="hero"><div class="container">
        <div class="breadcrumb"><a href="{{ route('guest.home') }}">Beranda</a><span>/</span> Kamus Limbah</div>
        <div class="page-hero-grid"><div><div class="eyebrow"><span class="status-dot"></span> {{ $pageContent['hero']['eyebrow'] }}</div><h1>{{ $pageContent['hero']['headline_before'] }} <em>{{ $pageContent['hero']['headline_emphasis'] }}</em></h1></div><p>{{ $pageContent['hero']['description'] }}</p></div>
    </div></section>
    <section class="section" data-public-content-collection="glossary" data-public-preview-section="search"><div class="container glossary-container">
        <label class="education-search-label" for="public-glossary-search">{{ $pageContent['search']['label'] }}</label>
        <input id="public-glossary-search" class="education-search" type="search" placeholder="{{ $pageContent['search']['placeholder'] }}" autocomplete="off" data-public-glossary-search>
        <p class="education-search-status" data-public-glossary-status role="status" aria-live="polite"></p>
        <dl class="public-glossary-list" data-public-glossary-list data-public-content-list="glossary">
            @foreach ($materials as $material)
                <div data-public-glossary-term data-public-content-id="{{ $material->id }}" data-public-content-sort-order="{{ $material->sort_order }}"><dt>{{ $material->title }}</dt><dd>{{ trim($material->summary.' '.$material->body) }}</dd></div>
            @endforeach
        </dl>
        <div class="education-disclaimer">{{ $pageContent['search']['disclaimer'] }}</div>
    </div></section>
@endsection
