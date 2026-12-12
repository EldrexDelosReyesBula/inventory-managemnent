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
            ->assertSee('FAQ');
    }

    public function test_internal_docs_are_not_listed_or_reachable(): void
    {
        $this->get(route('docs.index'))
            ->assertDontSee('Architecture')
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
