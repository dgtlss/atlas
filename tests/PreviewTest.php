<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Tests;

use Dgtlss\Atlas\Contracts\TokenEstimator;
use Dgtlss\Atlas\Preview\Reader;
use Dgtlss\Atlas\Preview\Tokens;
use Illuminate\Support\Facades\Artisan;

final class PreviewTest extends TestCase
{
    public function test_byte_for_byte_preview_and_budgets(): void
    {
        $this->app->instance(TokenEstimator::class, new class implements TokenEstimator
        {
            public function count(string $content): int
            {
                return 42;
            }

            public function label(): string
            {
                return 'test';
            }
        });
        foreach (['page', 'presented', 'query-disabled'] as $name) {
            foreach (['markdown' => 'text/markdown', 'json' => 'application/json'] as $format => $type) {
                $expected = $this->get('/'.$name, ['Accept' => $type])->getContent();
                $this->assertSame(0, Artisan::call("atlas:preview $name --format=$format --max-tokens=42"));
                $this->assertSame($expected, Artisan::output());
            }
        }
        $this->artisan('atlas:preview page --max-tokens=41')->assertFailed();
        $this->artisan('atlas:routes')->assertSuccessful();
        $this->artisan('atlas:doctor')->assertSuccessful();
        $this->artisan('atlas:generate')->assertFailed();
        $this->get('/_atlas')->assertNotFound();
        $this->get('/llms.txt')->assertNotFound();
    }

    public function test_denied_previews_never_return_page_content(): void
    {
        foreach (['plain', 'non-html', 'protected', 'redirecting', 'streamed', 'https://example.org', 'markdown-only --format=json'] as $name) {
            $this->assertSame(1, Artisan::call("atlas:preview $name"));
            $this->assertStringNotContainsString('Atlas Docs', Artisan::output());
        }
    }

    public function test_diagnostics_do_not_fall_back_to_full_page(): void
    {
        config(['atlas.extract.include' => '#missing']);
        $r = app(Reader::class)->read('page');
        $this->assertNotEmpty($r['warnings']);
        $this->assertStringNotContainsString('Expose your Laravel', $r['body']);
        config(['atlas.extract.include' => 'main > h1']);
        $this->artisan('atlas:doctor')->assertFailed();
        config(['atlas.renderers' => ['duplicate' => ['type' => 'text/markdown', 'renderer' => TitleOnly::class]]]);
        $this->artisan('atlas:doctor')->assertFailed();
    }

    public function test_optional_models(): void
    {
        if (! getenv('ATLAS_TOKEN_TESTS')) {
            $this->markTestSkipped('Set ATLAS_TOKEN_TESTS=1 to fetch tokenizer vocabularies.');
        }
        foreach (['gpt-4', 'gpt-4o'] as $model) {
            $this->assertSame(2, app(Tokens::class)->estimator($model)->count('hello world'));
        }
    }
}
