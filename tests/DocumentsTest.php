<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Tests;

use Dgtlss\Atlas\AtlasDocument;
use Dgtlss\Atlas\Contracts\CacheRevision;
use Dgtlss\Atlas\Contracts\DocumentPresenter;
use Dgtlss\Atlas\Contracts\Renderer;
use Dgtlss\Atlas\Support\AtlasContext;
use Dgtlss\Atlas\Support\HtmlDocument;
use Illuminate\Auth\GenericUser;

final class Story implements CacheRevision, DocumentPresenter
{
    public static int $calls = 0;

    public static ?string $version = 'a';

    public function present(AtlasContext $context): AtlasDocument
    {
        self::$calls++;

        return new AtlasDocument('Story', $context->url(), "# Hello\n\n<span>raw</span>", metadata: ['language' => app()->getLocale()], text: 'Hello');
    }

    public function revision(AtlasContext $context): ?string
    {
        return self::$version;
    }
}

final class TitleOnly implements Renderer
{
    public function render(AtlasDocument $document): string
    {
        return $document->title;
    }
}

final class DocumentsTest extends TestCase
{
    public function test_document_precedence_and_other_renderers(): void
    {
        config(['atlas.renderers' => ['title' => ['type' => 'text/x-title', 'renderer' => TitleOnly::class]]]);
        $this->app['router']->get('/story', fn () => response('ignored'))->atlas([
            'formats' => ['markdown', 'json', 'jsonl', 'text', 'title'], 'presenter' => Story::class,
            'markdown_transformer' => Fixtures\CountingMarkdownTransformer::class, 'extract' => ['include' => 'not a selector'],
        ]);
        $this->get('/story?atlas=json')->assertJsonPath('content', "# Hello\n\n<span>raw</span>");
        $this->get('/story?atlas=markdown')->assertSee('<span>raw</span>', false);
        $this->get('/story?atlas=text')->assertContent('Hello');
        $this->get('/story', ['Accept' => 'text/x-title'])->assertContent('Story');
        $jsonl = $this->get('/story?atlas=jsonl')->getContent();
        $this->assertSame(1, substr_count($jsonl, "\n"));
        $this->assertSame('Story', json_decode($jsonl, true)['title']);
    }

    public function test_shared_clean_root_and_code(): void
    {
        $this->app['router']->get('/dir/item', fn () => response('<article>Wrong</article><main id="story"><h1>Hello 世界</h1><div class="sidebar">Menu</div><h2>More</h2><h2>More</h2><h2 id="more">Fixed</h2><p>Héllo <a href="../next">next</a></p><div data-atlas-ignore>Ignore</div><pre><code>  x'."\n\n\n".'  y</code></pre></main>'))->atlas(['extract' => ['include' => '#story', 'exclude' => ['.sidebar']]]);
        config(['atlas.metadata.include_frontmatter' => false]);
        $md = $this->get('/dir/item?atlas=markdown')->getContent();
        $json = $this->get('/dir/item?atlas=json')->json();
        $this->assertSame($md, $json['content']);
        $this->assertStringContainsString("  x\n\n\n  y", $md);
        $this->assertStringContainsString('http://localhost/next', $md);
        $this->assertStringContainsString('世界', $md);
        $this->assertStringNotContainsString('Menu', $md);
        $this->assertStringNotContainsString('Ignore', $md);
        $this->assertSame(['more-2', 'more-3', 'more'], array_slice(array_column($json['headings'], 'id'), 1));
        $missing = new HtmlDocument('<p>Never reveal', ['include' => '#absent']);
        $this->assertNotEmpty($missing->warnings);
        $this->assertSame('', $missing->primaryHtml());
        $this->assertSame('fragment', (new HtmlDocument('<p>fragment'))->summary());
    }

    public function test_cache_scope_revision_and_bypasses(): void
    {
        $this->app['router']->get('/story', fn () => response('ignored'))->atlas(['cache' => ['enabled' => true, 'vary' => ['header:X-Tenant']], 'presenter' => Story::class]);
        Story::$calls = 0;
        Story::$version = 'a';
        $read = fn ($tenant = 'a', $url = '/story?atlas=json') => $this->get($url, ['X-Tenant' => $tenant])->assertOk();
        $read();
        $read();
        $this->assertSame(1, Story::$calls);
        $read('b');
        $read('a', '/story?atlas=json&page=1');
        app()->setLocale('de');
        $read();
        Story::$version = 'b';
        $read();
        config(['atlas.cache.version' => '2']);
        $read();
        $this->assertSame(6, Story::$calls);
        Story::$version = null;
        $read();
        $read();
        Story::$version = 'b';
        $this->actingAs(new GenericUser(['id' => 10]));
        $read();
        $read();
        $this->actingAs(new GenericUser(['id' => 11]));
        $read();
        $this->assertSame(11, Story::$calls);
    }

    public function test_head_and_skipped_responses(): void
    {
        $r = $this->call('HEAD', '/page?atlas=json');
        $r->assertOk()->assertHeader('X-Atlas-Format', 'json')->assertContent('');
        $this->app['router']->post('/write', fn () => response('<p>write</p>'))->atlas();
        $this->post('/write?atlas=json')->assertHeaderMissing('Vary')->assertHeaderMissing('X-Atlas-Format');
        foreach ([204, 205, 206, 404] as $status) {
            $this->app['router']->get("/status/$status", fn () => response('Text', $status))->atlas();
            $this->get("/status/$status?atlas=json")->assertHeaderMissing('X-Atlas-Format');
        }
        $this->app['router']->get('/encoded', fn () => response('encoded')->header('Content-Encoding', 'gzip'))->atlas();
        $this->get('/encoded?atlas=json')->assertHeaderMissing('X-Atlas-Format');
        $this->app['router']->get('/vary', fn () => response('vary')->header('Vary', '*')->header('Link', '<next>; rel="next"')->header('Digest', 'old')->header('Content-Length', '4'))->atlas();
        $r = $this->get('/vary?atlas=json')->assertHeader('Vary', '*')->assertHeaderMissing('Digest')->assertHeaderMissing('Content-Length');
        $this->assertContains('<next>; rel="next"', $r->headers->all('link'));
    }

    public function test_no_store_never_reuses_a_payload(): void
    {
        Story::$calls = 0;
        $this->app['router']->get('/no-store', fn () => response('x')->header('Cache-Control', 'no-store'))->atlas(['cache' => true, 'presenter' => Story::class]);
        $this->get('/no-store?atlas=json');
        $this->get('/no-store?atlas=json');
        $this->assertSame(2, Story::$calls);
    }
}
