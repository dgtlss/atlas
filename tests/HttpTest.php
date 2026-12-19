<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Tests;

use Dgtlss\Atlas\AtlasManager;
use Dgtlss\Atlas\Support\HtmlDocument;
use PHPUnit\Framework\Attributes\DataProvider;

class HttpTest extends TestCase
{
    public static function preferences(): array
    {
        return [
            ['text/html, application/json;q=0.2', null],
            ['text/markdown;q=0', null],
            ['application/json;q=0,text/markdown;q=0', null],
            ['*/*;q=1, application/json;q=0.3', null],
            ['application/json,text/html', null],
            ['application/json,text/markdown', 'json'],
            ['text/markdown;q=0.8,application/json;q=0.9', 'json'],
            ['text/*;q=0.4,application/json', 'json'],
            ['application/*', null],
            ['application/json,*/*', 'json'],
            ['text/html;q=0,*/*,text/markdown;q=0.5', 'markdown'],
            ['text/markdown;q=0,*/*', null],
        ];
    }

    #[DataProvider('preferences')]
    public function test_accept(string $accept, ?string $format): void
    {
        $r = $this->get('/page', ['Accept' => $accept]);
        $r->assertOk()->assertHeader('Vary', 'Accept');
        $this->assertSame($format, $r->headers->get('X-Atlas-Format'));
    }

    public function test_array_query_and_disabled_global_override(): void
    {
        $this->get('/page?atlas[]=json')->assertOk()->assertHeaderMissing('X-Atlas-Format');
        $this->get('/page?atlas[]=json', ['Accept' => 'application/json'])->assertJsonPath('title', 'Atlas Docs');
        config(['atlas.negotiation.allow_query_parameter' => false]);
        $this->get('/page?atlas=json', ['Accept' => 'text/markdown'])->assertHeader('X-Atlas-Source-URL', 'http://localhost/page?atlas=json');
    }

    public function test_preservation_and_content_aware_cache(): void
    {
        $value = 'First';
        $this->app['router']->get('/story', function () use (&$value) {
            return response("<main><p>$value</p></main>")->header('Vary', 'Accept-Language')->header('ETag', '"html"');
        })->atlas(['cache' => true]);
        foreach (['First', 'Updated'] as $value) {
            $r = $this->get('/story', ['Accept' => 'application/json']);
            $r->assertJsonPath('content', $value);
            $this->assertSame(['Accept-Language', 'Accept'], $r->baseResponse->getVary());
            $this->assertNotSame('"html"', $r->headers->get('ETag'));
        }
        $this->get('/story')->assertHeader('ETag', '"html"')->assertHeaderMissing('X-Atlas-Format');
    }

    public function test_scoped_content(): void
    {
        $doc = new HtmlDocument('<html><body><nav><h2>Menu</h2><p>News</p></nav><main><h1>Story</h1><p>Intro</p></main><footer>Noise</footer></body></html>');
        $this->assertSame('Intro', $doc->summary());
        $this->assertSame(['Story'], array_column($doc->headings(), 'text'));
        $this->assertStringNotContainsString('Noise', $doc->primaryText());
    }

    public function test_route_merging(): void
    {
        $route = $this->app['router']->get('/nested', fn () => response('<main>Hi</main>'))->atlas(['formats' => ['json', 'markdown']])->atlas(['formats' => ['json'], 'cache' => ['ttl' => 900]]);
        $o = app(AtlasManager::class)->optionsFor($route);
        $this->assertSame(['json'], $o['formats']);
        $this->assertFalse($o['cache']['enabled']);
    }
}
