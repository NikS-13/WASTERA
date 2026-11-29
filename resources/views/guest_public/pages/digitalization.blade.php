@extends('guest_public.layouts.guest')

@section('title', 'Digitalisasi dan Edukasi')

@section('content')
    <section class="page-hero digital-hub-hero" data-public-preview-section="hero">
        <div class="digital-world-scene" aria-hidden="true">
            <svg viewBox="0 0 1440 470" role="presentation" shape-rendering="crispEdges" preserveAspectRatio="xMidYMax slice">
                <g class="pixel-world-clouds" fill="#fff">
                    <path d="M75 132h32v-16h32V96h64v16h32v20h32v20h-64v12H139v-12H75z"/>
                    <path d="M856 76h28V60h36V44h64v16h28v20h28v20H984v12H920V96h-64z"/>
                    <path d="M1190 151h24v-12h32v-16h52v16h24v12h24v16h-52v12h-52v-12h-52z"/>
                </g>
                <g class="pixel-world-sun">
                    <rect x="1120" y="46" width="56" height="56" fill="#f3c86c"/>
                    <rect x="1104" y="62" width="88" height="24" fill="#f3c86c"/>
                    <rect x="1136" y="30" width="24" height="88" fill="#f3c86c"/>
                    <rect x="1128" y="54" width="40" height="40" fill="#ffe69a"/>
                </g>
                <g class="pixel-world-island pixel-world-island-small">
                    <path d="M92 264h20v-12h36v-12h68v12h32v12h32v18h-24v18h-24v18h-32v16h-36v-16h-32v-18h-24v-18H92z" fill="#687e59"/>
                    <path d="M92 256h24v-12h44v-12h44v12h48v12h32v16H92z" fill="#67a66a"/>
                    <rect x="126" y="242" width="18" height="14" fill="#87c77a"/>
                    <rect x="194" y="238" width="22" height="18" fill="#4d925b"/>
                    <path d="M147 205h14v-14h14v-14h42v14h14v14h14v37h-98z" fill="#9b7353"/>
                    <path d="M147 205h14v-14h14v-14h42v14h14v14h14v10h-98z" fill="#d9a85d"/>
                    <rect x="165" y="216" width="19" height="26" fill="#345a48"/>
                    <rect x="195" y="216" width="25" height="18" fill="#b9e6d0"/>
                    <rect x="200" y="221" width="15" height="13" fill="#5d9d86"/>
                    <rect x="112" y="206" width="8" height="34" fill="#684d39"/>
                    <rect x="104" y="198" width="24" height="8" fill="#498457"/>
                    <rect x="108" y="190" width="16" height="8" fill="#64a76a"/>
                </g>
                <g class="pixel-world-island pixel-world-island-main">
                    <path d="M384 326h44v-14h48v-14h68v-14h48v14h64v-14h64v-14h76v14h48v14h54v14h64v14h50v18h-30v18h-28v20h-38v18h-62v14h-78v-14h-62v14h-76v-14h-62v-18h-52v-18h-52v-20h-40z" fill="#657b53"/>
                    <path d="M384 312h54v-14h76v-14h76v14h58v-14h82v-14h80v14h64v14h74v14h90v18H384z" fill="#68a966"/>
                    <path d="M428 312h28v-14h34v14h20v18h-82z" fill="#8bc878"/>
                    <path d="M760 298h38v-14h32v14h34v18h-104z" fill="#8bc878"/>
                    <path d="M1102 312h32v-14h44v14h30v18h-106z" fill="#8bc878"/>
                    <g class="pixel-world-building">
                        <path d="M562 224h18v-14h18v-14h84v14h18v14h18v88H562z" fill="#d7e8d0"/>
                        <path d="M562 224h18v-14h18v-14h84v14h18v14h18v12H562z" fill="#e9c277"/>
                        <rect x="578" y="246" width="30" height="22" fill="#6da4a0"/>
                        <rect x="616" y="246" width="30" height="22" fill="#6da4a0"/>
                        <rect x="656" y="242" width="44" height="70" fill="#8ebd82"/>
                        <rect x="666" y="258" width="14" height="14" fill="#e6efc5"/>
                        <rect x="689" y="258" width="11" height="11" fill="#e6efc5"/>
                        <rect x="670" y="285" width="18" height="27" fill="#426653"/>
                        <rect x="596" y="276" width="14" height="12" fill="#f1d586"/>
                    </g>
                    <g class="pixel-world-scale">
                        <rect x="775" y="287" width="132" height="9" fill="#40594a"/>
                        <rect x="788" y="296" width="106" height="13" fill="#d7d9bb"/>
                        <rect x="797" y="309" width="9" height="12" fill="#40594a"/>
                        <rect x="876" y="309" width="9" height="12" fill="#40594a"/>
                        <rect x="824" y="265" width="43" height="22" fill="#eaf3df"/>
                        <rect x="830" y="270" width="29" height="12" fill="#6ba77b"/>
                        <path d="M840 274h9v4h-9z" fill="#fff"/>
                    </g>
                    <g class="pixel-world-tree">
                        <rect x="1008" y="276" width="13" height="36" fill="#795a3d"/>
                        <rect x="994" y="250" width="40" height="26" fill="#357e50"/>
                        <rect x="1002" y="236" width="26" height="14" fill="#65a963"/>
                        <rect x="986" y="260" width="14" height="14" fill="#4c9659"/>
                        <rect x="1028" y="258" width="15" height="16" fill="#4c9659"/>
                    </g>
                    <g class="pixel-world-character">
                        <rect x="944" y="247" width="28" height="22" fill="#d89a68"/>
                        <rect x="940" y="241" width="36" height="10" fill="#234a3b"/>
                        <rect x="944" y="268" width="30" height="36" fill="#2c6e57"/>
                        <rect x="950" y="275" width="18" height="20" fill="#f0c95d"/>
                        <rect x="936" y="274" width="8" height="22" fill="#d89a68"/>
                        <rect x="974" y="274" width="8" height="22" fill="#d89a68"/>
                        <rect x="948" y="304" width="10" height="15" fill="#345243"/>
                        <rect x="964" y="304" width="10" height="15" fill="#345243"/>
                        <rect x="950" y="251" width="5" height="5" fill="#203c35"/>
                        <rect x="965" y="251" width="5" height="5" fill="#203c35"/>
                    </g>
                    <g class="pixel-world-truck">
                        <rect x="1176" y="267" width="74" height="36" fill="#e9f1dc"/>
                        <rect x="1184" y="259" width="44" height="11" fill="#e9f1dc"/>
                        <rect x="1228" y="276" width="33" height="27" fill="#319478"/>
                        <rect x="1237" y="268" width="18" height="13" fill="#86c8bc"/>
                        <rect x="1185" y="276" width="35" height="8" fill="#319478"/>
                        <rect x="1195" y="301" width="18" height="15" fill="#354a3c"/>
                        <rect x="1235" y="301" width="18" height="15" fill="#354a3c"/>
                        <rect x="1200" y="306" width="8" height="6" fill="#bcc6a8"/>
                        <rect x="1240" y="306" width="8" height="6" fill="#bcc6a8"/>
                    </g>
                </g>
                <g class="pixel-world-island pixel-world-island-far">
                    <path d="M1050 188h30v-12h40v-12h68v12h40v14h30v20h-40v16h-48v14h-68v-14h-46v-16h-26z" fill="#6c8058"/>
                    <path d="M1050 176h44v-12h64v-12h42v12h58v12h40v16h-248z" fill="#73ad6b"/>
                    <rect x="1126" y="130" width="15" height="46" fill="#77573c"/>
                    <rect x="1112" y="120" width="42" height="10" fill="#478b58"/>
                    <rect x="1118" y="108" width="30" height="12" fill="#69aa69"/>
                    <rect x="1110" y="142" width="12" height="18" fill="#548f5b"/>
                    <rect x="1142" y="138" width="14" height="20" fill="#548f5b"/>
                </g>
                <g class="pixel-world-birds" fill="#4c7f69">
                    <path d="M339 126h16v6h-16zM355 132h8v6h-8zM373 105h12v5h-12zM385 110h7v5h-7z"/>
                    <path d="M749 155h13v5h-13zM762 160h8v5h-8z"/>
                </g>
            </svg>
            <span class="pixel-world-caption">RUANG BELAJAR DIGITAL <i aria-hidden="true"></i> DUNIA ILUSTRASI</span>
        </div>
        <div class="container">
            <div class="breadcrumb"><a href="{{ route('guest.home') }}">Beranda</a><span>/</span>Digitalisasi &amp; Edukasi</div>
            <div class="page-hero-grid digital-hub-hero-grid">
                <div>
                    <div class="eyebrow"><span class="status-dot"></span> {{ $pageContent['hero']['eyebrow'] }}</div>
                    <h1>{{ $pageContent['hero']['headline_before'] }} <em>{{ $pageContent['hero']['headline_emphasis'] }}</em></h1>
                    <p class="digital-hub-lead">{{ $pageContent['hero']['lead'] }}</p>
                    <a class="button button-primary digital-hub-cta" href="{{ route('guest.education') }}">
                        <span class="pixel-cta-icon" aria-hidden="true"></span> {{ $pageContent['hero']['button_label'] }} <span class="pixel-cta-spark" aria-hidden="true"></span>
                    </a>
                    <p class="digital-hub-note">{{ $pageContent['hero']['note'] }}</p>
                </div>
                <p class="sr-only">Ilustrasi pixel-art pulau-pulau belajar, bangunan, kendaraan, jembatan timbang, pepohonan, dan karakter pemandu.</p>
            </div>
        </div>
    </section>

    <section class="section digital-map-section" data-card-reading data-public-preview-section="deck" data-public-content-collection="digitalization" data-draw-count="{{ $pageContent['deck']['draw_count'] }}">
        <div class="container">
            <div class="section-heading">
                <div><div class="section-kicker">{{ $pageContent['deck']['kicker'] }} <span class="digital-map-coordinates">WASTERA DECK — {{ sprintf('%02d', $digitalizationCards->count()) }}</span></div><h2>{{ $pageContent['deck']['headline_before'] }}<br><em>{{ $pageContent['deck']['headline_emphasis'] }}</em></h2></div>
                <div class="reading-intro">
                    <p>{{ $pageContent['deck']['intro'] }}</p>
                    <button class="button button-primary reading-draw-button" type="button" data-draw-reading-cards>
                        <span class="pixel-map-icon" aria-hidden="true"></span> <span data-draw-button-label>{{ $pageContent['deck']['draw_button'] }}</span> <span data-draw-count-label>{{ $pageContent['deck']['draw_count'] }}</span> kartu
                    </button>
                </div>
            </div>
            <p class="reading-status" data-reading-status role="status" aria-live="polite">{{ $pageContent['deck']['status'] }}</p>
            <div class="digital-hub-grid reading-card-grid" data-public-content-list="digitalization">
                @forelse ($digitalizationCards as $card)
                    @php($cardLinkParts = parse_url($card->link_url))
                    @php($cardLinkScheme = $cardLinkParts['scheme'] ?? request()->getScheme())
                    @php($cardLinkPort = $cardLinkParts['port'] ?? ($cardLinkScheme === 'https' ? 443 : 80))
                    @php($cardIsExternal = strtolower($cardLinkParts['host'] ?? '') !== strtolower(request()->getHost()) || $cardLinkScheme !== request()->getScheme() || $cardLinkPort !== request()->getPort())
                    <article class="reading-card" data-reading-card data-reading-key="{{ $card->slug }}" data-public-content-id="{{ $card->id }}" data-public-content-sort-order="{{ $card->sort_order }}">
                        <div class="reading-card-inner">
                            <div class="reading-card-back" aria-hidden="true"><img src="{{ asset('images/wastera-icon.png') }}" alt=""><strong>WASTERA</strong><span>RUANG BELAJAR</span><i>{{ sprintf('%02d', $loop->iteration) }} — {{ sprintf('%02d', $digitalizationCards->count()) }}</i></div>
                            <a class="reading-card-front" data-reading-card-link href="{{ $card->link_url }}" aria-hidden="true" tabindex="-1" hidden @if ($cardIsExternal) target="_blank" rel="noopener noreferrer" @endif>
                                <span class="reading-card-art" aria-hidden="true"><svg viewBox="0 0 64 64" shape-rendering="crispEdges"><path fill="#367c4f" d="M29 51h6v-8h5v-6h8v-6h6v-8h-8v5h-8v5h-6v6h-8v6h5z"/><path fill="#78b76c" d="M22 30h-6v-8h8v-6h8v8h-5v6h-5v7h-5v-7z"/></svg></span>
                                <span class="reading-card-level">{{ $card->category }}</span>
                                <strong data-reading-title>{{ $card->title }}</strong>
                                <span class="reading-card-description">{{ $card->summary }}</span>
                                <span class="reading-card-action">{{ $card->body ?: 'Buka materi' }} <b class="pixel-action-marker" aria-hidden="true"></b></span>
                            </a>
                        </div>
                    </article>
                @empty
                    <p class="education-empty" data-public-content-empty>Belum ada kartu belajar yang diterbitkan.</p>
                @endforelse
            </div>
            <p class="digital-map-disclaimer"><span aria-hidden="true">i</span> {{ $pageContent['deck']['disclaimer'] }}</p>
        </div>
    </section>

    <section class="section section-dark digital-hub-bottom" data-public-preview-section="closing">
        <div class="container digital-hub-bottom-inner">
            <div><div class="section-kicker">{{ $pageContent['closing']['eyebrow'] }}</div><h2>{{ $pageContent['closing']['headline_before'] }}<br><em>{{ $pageContent['closing']['headline_emphasis'] }}</em></h2><p class="digital-hub-bottom-copy">{{ $pageContent['closing']['description'] }}</p></div>
            <div class="digital-hub-bottom-links">
                <a href="{{ route('guest.flow') }}">Lihat alur pencatatan WASTERA <span class="pixel-action-marker" aria-hidden="true"></span></a>
                <a href="{{ route('guest.articles') }}">Baca artikel dan informasi <span class="pixel-action-marker" aria-hidden="true"></span></a>
                <a href="{{ route('guest.home') }}">Kembali ke beranda <span class="pixel-action-marker" aria-hidden="true"></span></a>
            </div>
        </div>
    </section>
@endsection
