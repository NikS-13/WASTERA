@if ($sections->isNotEmpty())
    <section class="public-managed-sections" aria-label="Informasi tambahan" data-public-managed-position="{{ $position }}">
        <div class="container public-managed-sections-grid">
            @foreach ($sections as $section)
                <article class="public-managed-section" data-public-managed-section="{{ $section->id }}">
                    <span class="public-managed-section-label">INFORMASI</span>
                    <h2>{{ $section->title }}</h2>
                    <p>{{ $section->body }}</p>
                    @if ($section->link_label && $section->link_url)
                        <a class="public-managed-section-link" href="{{ $section->link_url }}">{{ $section->link_label }}</a>
                    @endif
                </article>
            @endforeach
        </div>
    </section>
@endif
