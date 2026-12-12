<?php

namespace App\Http\Controllers;

use Illuminate\View\View;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\MarkdownConverter;

/**
 * Public documentation: a curated, member-facing subset of the docs,
 * rendered from Markdown files in docs/public/.
 *
 * Only the allowlisted slugs below are reachable. Internal material in
 * docs/ (architecture, database, deployment, development, operations,
 * security, API references, ...) is deliberately not exposed here.
 */
class PublicDocsController extends Controller
{
    /** @var array<string, array{title:string, description:string, icon:string, file:string, topics:array<int,string>}> */
    public const DOCS = [
        'overview' => [
            'title' => 'Stockroom Overview',
            'description' => 'What Stockroom is, who it is for, and everything the workspace can do.',
            'icon' => 'fa-solid fa-layer-group',
            'file' => 'overview.md',
            'topics' => ['Workspace', 'Features', 'Access'],
        ],
        'getting-started' => [
            'title' => 'Getting Started',
            'description' => 'Sign in with OnePass, navigate on desktop or mobile, and use your profile menu.',
            'icon' => 'fa-solid fa-rocket',
            'file' => 'getting-started.md',
            'topics' => ['OnePass sign-in', 'Navigation', 'Mobile'],
        ],
        'using-inventory' => [
            'title' => 'Using Inventory',
            'description' => 'Products, barcodes, receiving and issuing stock, alerts, purchase orders, and suppliers.',
            'icon' => 'fa-solid fa-boxes-stacked',
            'file' => 'using-inventory.md',
            'topics' => ['Stock in/out', 'Barcodes', 'Low stock'],
        ],
        'reports-and-analytics' => [
            'title' => 'Reports & Analytics',
            'description' => 'Dashboard cards, the 7-day activity chart, KPIs, and how restock levels are decided.',
            'icon' => 'fa-solid fa-chart-column',
            'file' => 'reports-and-analytics.md',
            'topics' => ['Dashboard', 'KPIs', 'Thresholds'],
        ],
        'system-architecture' => [
            'title' => 'System Architecture & Design',
            'description' => 'How Stockroom is built: layers, request lifecycle, identity, integrations, and operations.',
            'icon' => 'fa-solid fa-diagram-project',
            'file' => 'system-architecture.md',
            'topics' => ['Architecture', 'Security', 'Integrations'],
        ],
        'database-design' => [
            'title' => 'Database Design',
            'description' => 'Collections, fields, relationships, and example documents behind the workspace data.',
            'icon' => 'fa-solid fa-database',
            'file' => 'database-design.md',
            'topics' => ['Firestore', 'Schema', 'Data model'],
        ],
        'features-and-decisions' => [
            'title' => 'Features & Decisions',
            'description' => 'Full capability map by area, roles, and the design decisions behind the system.',
            'icon' => 'fa-solid fa-list-check',
            'file' => 'features-and-decisions.md',
            'topics' => ['Capabilities', 'Roles', 'Decisions'],
        ],
        'faq' => [
            'title' => 'FAQ',
            'description' => 'Access, privacy, mobile use, refused dispatches, and who to contact for help.',
            'icon' => 'fa-solid fa-circle-question',
            'file' => 'faq.md',
            'topics' => ['Help', 'Privacy', 'Support'],
        ],
    ];

    public function index(): View
    {
        return view('docs.index', [
            'docs' => $this->docList(),
        ]);
    }

    public function show(string $slug): View
    {
        abort_unless(isset(self::DOCS[$slug]), 404);

        $doc = self::DOCS[$slug] + ['slug' => $slug];
        $path = base_path('docs/public/'.$doc['file']);
        abort_unless(is_file($path), 404);

        $slugs = array_keys(self::DOCS);
        $position = array_search($slug, $slugs, true);

        return view('docs.show', [
            'doc' => $doc,
            'docs' => $this->docList(),
            'contentHtml' => $this->renderMarkdown((string) file_get_contents($path)),
            'previous' => $position > 0 ? $this->summary($slugs[$position - 1]) : null,
            'next' => isset($slugs[$position + 1]) ? $this->summary($slugs[$position + 1]) : null,
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    private function docList(): array
    {
        return array_map(
            fn (string $slug, array $doc): array => $doc + ['slug' => $slug],
            array_keys(self::DOCS),
            self::DOCS
        );
    }

    /** @return array<string, mixed>|null */
    private function summary(string $slug): ?array
    {
        return isset(self::DOCS[$slug]) ? self::DOCS[$slug] + ['slug' => $slug] : null;
    }

    private function renderMarkdown(string $markdown): string
    {
        $environment = new Environment([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'heading_permalink' => [
                'id_prefix' => '',
                'fragment_prefix' => '',
                'apply_id_to_heading' => true,
                'insert' => 'before',
                'min_heading_level' => 2,
                'max_heading_level' => 3,
                'symbol' => '#',
                'title' => 'Permalink to this section',
            ],
        ]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new GithubFlavoredMarkdownExtension());
        $environment->addExtension(new HeadingPermalinkExtension());

        $html = (new MarkdownConverter($environment))->convert($markdown)->getContent();

        // Fenced ```mermaid blocks become live diagrams on the client.
        $html = preg_replace_callback(
            '/<pre><code class="language-mermaid">(.*?)<\/code><\/pre>/s',
            fn (array $matches): string => '<pre class="mermaid">'
                .htmlspecialchars(html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8')
                .'</pre>',
            $html
        ) ?? $html;

        return $html;
    }
}
