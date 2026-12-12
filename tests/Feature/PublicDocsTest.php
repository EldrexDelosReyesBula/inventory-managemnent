<?php

namespace Tests\Feature;

use App\Http\Controllers\PublicDocsController;
use Tests\TestCase;

class PublicDocsTest extends TestCase
{
    public function test_landing_page_lists_only_public_guides_without_sign_in(): void
    {
        $this->get(route('docs.index'))
            ->assertOk()
            ->assertSee('Stockroom documentation')
            ->assertSee('Stockroom Overview')
            ->assertSee('Getting Started')
            ->assertSee('Using Inventory')
            ->assertSee('Reports &amp; Analytics', false)
            ->assertSee('System Architecture &amp; Design', false)
            ->assertSee('Database Design')
            ->assertSee('Features &amp; Decisions', false)
            ->assertSee('FAQ')
            ->assertSee('id="docsBackBtn"', false)
            ->assertDontSee('>All guides</a>', false);
    }

    public function test_internal_docs_are_not_listed_or_reachable(): void
    {
        $this->get(route('docs.index'))
            ->assertDontSee('deployment', false)
            ->assertDontSee('Firebase');

        foreach (['architecture', 'database', 'data-flow', 'development', 'operations', 'security', 'api-reference', 'beginner-guide', 'firebase-onepass-setup', 'user-guide'] as $slug) {
            $this->get('/docs/'.$slug)->assertNotFound();
        }
    }

    public function test_doc_page_renders_markdown_code_block_and_mermaid(): void
    {
        $page = $this->get(route('docs.show', 'using-inventory'))->assertOk();

        $page->assertSee('<h1', false)
            ->assertSee('stock lifecycle')
            ->assertSee('language-json', false)
            ->assertSee('class="mermaid"', false)
            ->assertSee('flowchart TD', false)
            ->assertSee('--&gt;', false)
            ->assertDontSee('language-mermaid', false)
            ->assertSee('Stock In');
    }

    public function test_unknown_and_traversal_slugs_return_404(): void
    {
        $this->get('/docs/does-not-exist')->assertNotFound();
        $this->get('/docs/..%2Farchitecture')->assertNotFound();
        $this->get('/docs/%2e%2e%2fuser-guide')->assertNotFound();
    }

    public function test_system_design_docs_render_with_diagrams(): void
    {
        $this->get(route('docs.show', 'system-architecture'))
            ->assertOk()
            ->assertSee('System Architecture')
            ->assertSee('class="mermaid"', false)
            ->assertSee('Firestore');

        $this->get(route('docs.show', 'database-design'))
            ->assertOk()
            ->assertSee('stock_movements')
            ->assertSee('purchase_orders')
            ->assertSee('class="mermaid"', false);

        $this->get(route('docs.show', 'features-and-decisions'))
            ->assertOk()
            ->assertSee('Capabilities by area');
    }

    public function test_login_page_has_a_documentation_button(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('View documentation')
            ->assertSee(route('docs.index'), false);
    }

    public function test_uptime_ping_endpoints_are_public_and_lightweight(): void
    {
        $this->get('/ping')->assertOk()->assertJson(['status' => 'ok', 'service' => 'stockroom']);
        $this->get('/healthz')->assertOk()->assertJson(['status' => 'ok']);
    }

    public function test_only_allowlisted_public_files_are_configured(): void
    {
        foreach (PublicDocsController::DOCS as $slug => $doc) {
            $this->assertFileExists(base_path('docs/public/'.$doc['file']), $slug);
            $this->assertStringStartsWith('docs/public/', 'docs/public/'.$doc['file']);
        }
        $this->assertArrayNotHasKey('architecture', PublicDocsController::DOCS);
        $this->assertArrayNotHasKey('development', PublicDocsController::DOCS);
    }
}
