@extends('docs.layout')

@section('title', 'Documentation')

@section('content')
    <section class="docs-hero">
        <p class="docs-kicker"><i class="fa-solid fa-book-open" aria-hidden="true"></i> Public guides · For members &amp; the public</p>
        <h1>Stockroom documentation</h1>
        <p class="docs-hero-sub">
            Everything a member needs to use the ICS inventory workspace — signing in with
            OnePass, day-to-day stock work, and reading the analytics. Internal development
            and system material is not published here.
        </p>
        <label class="docs-search">
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
            <input type="search" id="docsSearch" placeholder="Search guides…" aria-label="Search guides" autocomplete="off">
        </label>
    </section>

    <section class="docs-cards" id="docsCards" aria-label="Available guides">
        @foreach ($docs as $doc)
            <a class="docs-card"
               href="{{ route('docs.show', $doc['slug']) }}"
               data-search="{{ strtolower($doc['title'].' '.$doc['description'].' '.implode(' ', $doc['topics'])) }}">
                <span class="docs-card-icon" aria-hidden="true"><i class="{{ $doc['icon'] }}"></i></span>
                <span class="docs-card-title">{{ $doc['title'] }}</span>
                <span class="docs-card-desc">{{ $doc['description'] }}</span>
                <span class="docs-card-topics">
                    @foreach ($doc['topics'] as $topic)
                        <span class="docs-chip">{{ $topic }}</span>
                    @endforeach
                </span>
                <span class="docs-card-cta">Read guide <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span>
            </a>
        @endforeach
        <p class="docs-no-results" id="docsNoResults" hidden>No guides match your search.</p>
    </section>
@endsection

@push('scripts')
    <script>
        (function () {
            var input = document.getElementById('docsSearch');
            var cards = Array.prototype.slice.call(document.querySelectorAll('.docs-card'));
            var empty = document.getElementById('docsNoResults');
            if (!input) return;
            input.addEventListener('input', function () {
                var q = input.value.trim().toLowerCase();
                var visible = 0;
                cards.forEach(function (card) {
                    var show = !q || (card.getAttribute('data-search') || '').indexOf(q) !== -1;
                    card.hidden = !show;
                    if (show) visible++;
                });
                if (empty) empty.hidden = visible > 0;
            });
        })();
    </script>
@endpush
