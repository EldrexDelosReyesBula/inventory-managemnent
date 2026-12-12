@extends('docs.layout')

@section('title', $doc['title'])

@section('content')
    <div class="docs-shell">
        <aside class="docs-aside" aria-label="Documentation pages">
            <p class="docs-aside-title">Guides</p>
            <nav>
                @foreach ($docs as $item)
                    <a class="docs-aside-link {{ $item['slug'] === $doc['slug'] ? 'is-active' : '' }}"
                       href="{{ route('docs.show', $item['slug']) }}"
                       @if ($item['slug'] === $doc['slug']) aria-current="page" @endif>
                        <i class="{{ $item['icon'] }}" aria-hidden="true"></i>
                        <span>{{ $item['title'] }}</span>
                    </a>
                @endforeach
            </nav>
            <a class="docs-aside-home" href="{{ route('docs.index') }}">← All guides</a>
        </aside>

        <article class="docs-article">
            <nav class="docs-breadcrumb" aria-label="Breadcrumb">
                <a href="{{ route('docs.index') }}">Documentation</a>
                <span aria-hidden="true">/</span>
                <span aria-current="page">{{ $doc['title'] }}</span>
            </nav>

            <div class="prose">
                {!! $contentHtml !!}
            </div>

            <nav class="docs-pager" aria-label="More guides">
                @if ($previous)
                    <a class="docs-pager-card" href="{{ route('docs.show', $previous['slug']) }}">
                        <span class="docs-pager-label">← Previous</span>
                        <strong>{{ $previous['title'] }}</strong>
                    </a>
                @else
                    <span></span>
                @endif
                @if ($next)
                    <a class="docs-pager-card docs-pager-next" href="{{ route('docs.show', $next['slug']) }}">
                        <span class="docs-pager-label">Next →</span>
                        <strong>{{ $next['title'] }}</strong>
                    </a>
                @endif
            </nav>
        </article>
    </div>
@endsection

@push('scripts')
    <script>
        // Deferred CDN scripts run before DOMContentLoaded, so init there.
        window.addEventListener('DOMContentLoaded', function () {
            // Code highlighting (graceful no-op offline / if the CDN is blocked).
            if (window.hljs) {
                try { window.hljs.highlightAll(); } catch (e) { /* leave plain code blocks */ }
            }
            // Mermaid diagrams: fenced ```mermaid blocks arrive as <pre class="mermaid">.
            if (window.mermaid) {
                try {
                    window.mermaid.initialize({ startOnLoad: false, theme: 'default', securityLevel: 'strict' });
                    var rendered = typeof window.mermaid.run === 'function'
                        ? window.mermaid.run({ querySelector: '.mermaid' })
                        : window.mermaid.init(undefined, '.mermaid');
                    if (rendered && typeof rendered.catch === 'function') {
                        rendered.catch(function () { /* diagram source stays readable as text */ });
                    }
                } catch (e) { /* diagram source stays readable as text */ }
            }
        });
    </script>
@endpush
