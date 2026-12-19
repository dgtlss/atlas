<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Tests;

use Dgtlss\Atlas\Contracts\PageProvider;
use Dgtlss\Atlas\Discovery\BuildPage;
use Dgtlss\Atlas\Discovery\ColumbusAdapter;
use Dgtlss\Atlas\Discovery\Store;
use Illuminate\Bus\PendingBatch;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use RuntimeException;

final class Records implements PageProvider
{
    public static array $pages = [];

    public function pages(): iterable
    {
        yield from self::$pages;
    }
}

final class DiscoveryTest extends TestCase
{
    private string $path;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $this->path = sys_get_temp_dir().'/atlas-test-'.bin2hex(random_bytes(8));
        $app['config']->set('atlas.discovery.enabled', true);
        $app['config']->set('atlas.discovery.path', $this->path);
        $app['config']->set('atlas.discovery.providers', [Records::class]);
        $app['config']->set('atlas.headers.links', true);
        Records::$pages = [
            ['route' => 'translated', 'params' => ['lang' => 'en'], 'locale' => 'en'],
            ['route' => 'translated', 'params' => ['lang' => 'fr'], 'locale' => 'fr', 'full' => false],
        ];
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->path);
        parent::tearDown();
    }

    protected function defineRoutes($router): void
    {
        parent::defineRoutes($router);
        $router->aliasMiddleware('Mappable', Mappable::class);
        $router->get('/article', fn () => response('<h1>Article</h1><p>Shared</p>')->setPublic())->middleware('Mappable')->name('article')->atlas(['discovery' => ['full' => true]]);
        $router->get('/chapter/{lang}', fn ($lang) => response('<main><h1>Chapter '.e($lang).'</h1><p>Longform '.e($lang).'</p></main>')->setPublic())->name('translated')->atlas(['query_parameter' => 'type', 'discovery' => ['full' => true]]);
        $router->get('/header', fn () => response('<main>Static</main>')->setPublic())->name('header')->atlas(['query_parameter' => false, 'discovery' => ['full' => true]]);
        $router->get('/index-only', fn () => response('<h1>Index</h1><p>Never in full</p>')->setPublic())->name('index-only')->atlas(['discovery' => ['curated' => false]]);
        $router->get('/draft', fn () => response('draft')->setPublic())->name('draft')->atlas(['discovery' => ['published' => false]]);
        $router->get('/private', fn () => response('private'))->name('private')->atlas(['discovery' => []]);
        $router->get('/signed', fn () => response('signed')->setPublic())->middleware('signed')->name('signed')->atlas(['discovery' => []]);
        $router->get('/cookie', fn () => response('cookie')->cookie('x', 'y')->setPublic())->name('cookie')->atlas(['discovery' => []]);
        $router->get('/just-json', fn () => response('json')->setPublic())->name('just-json')->atlas(['formats' => ['json'], 'discovery' => []]);
    }

    public function test_approved_links_resolve_and_are_withdrawn(): void
    {
        $this->artisan('atlas:generate --full --dry-run')->assertSuccessful();
        $this->assertDirectoryDoesNotExist($this->path);
        $this->artisan('atlas:generate --full --check')->assertFailed();
        $this->assertDirectoryDoesNotExist($this->path);
        $this->assertSame(0, Artisan::call('atlas:generate --full'));
        $report = Artisan::output();
        foreach (['private', 'cookie', 'signed', 'draft', 'just-json'] as $name) {
            $this->assertStringContainsString("Skipped $name:", $report);
        }
        $index = $this->get('/llms.txt')->assertOk()->assertSee('Chapter fr')->assertDontSee('index-only')->getContent();
        $this->get('/sitemap.md')->assertSee('index-only')->assertDontSee('draft')->assertDontSee('private');
        $article = $this->get('/article?atlas=markdown')->getContent();
        $this->get('/llms-full.txt')->assertSee($article, false)->assertSee('Longform en')->assertDontSee('Longform fr')->assertDontSee('Never in full');
        preg_match_all('/\]\(<([^>]+)>\)/', $index, $matches);
        $this->assertCount(4, $matches[1]);
        foreach ($matches[1] as $url) {
            $r = $this->get($url)->assertOk();
            $this->assertStringStartsWith('text/markdown', $r->headers->get('Content-Type'));
            if (str_contains($url, '/atlas/pages/')) {
                $static = $url;
            }
        }
        $this->assertSame(['http://localhost/article'], iterator_to_array(app(ColumbusAdapter::class)->urls()));
        $this->assertSame(['article'], app(ColumbusAdapter::class)->withApprovedRoutes(fn () => array_map(fn ($r) => $r->uri(), Route::getRoutes()->getRoutes())));
        $this->assertCount(2, $this->get('/article')->headers->all('link'));
        $this->assertSame(0, Artisan::call('atlas:generate --full --check --incremental'));
        $this->assertStringContainsString('5 reused', Artisan::output());
        array_pop(Records::$pages);
        $this->artisan('atlas:generate --check')->assertFailed();
        $this->get('/llms.txt')->assertContent($index);
        $this->artisan('atlas:generate')->assertSuccessful();
        $this->get('/llms.txt')->assertDontSee('Chapter fr');
        $this->get('/sitemap.md')->assertDontSee('Chapter fr');
        $this->get('/llms-full.txt')->assertNotFound();
        $this->get($static)->assertNotFound();
        config(['atlas.discovery.enabled' => false]);
        $this->get('/llms.txt')->assertNotFound();
    }

    public function test_atomic_publication_strict_failures_and_limits(): void
    {
        $store = app(Store::class);
        $this->artisan('atlas:generate --full')->assertSuccessful();
        $id = $store->current();
        $this->artisan('atlas:generate --full')->assertSuccessful();
        $this->assertSame($id, $store->current());
        foreach (['--strict', '--max-bytes=25', '--max-tokens=1', '--queue --check'] as $flag) {
            $this->artisan("atlas:generate $flag")->assertFailed();
            $this->assertSame($id, $store->current());
        }
        $this->artisan('atlas:generate')->assertSuccessful();
        $published = $store->current();
        try {
            $store->publish($store->read($id), $id);
            $this->fail('A stale build published');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Another build', $e->getMessage());
        }
        $this->assertSame($published, $store->current());
        $bad = ['pages' => [], 'files' => ['llms.txt' => 'broken']];
        mkdir($store->directory().'/'.hash('sha256', Store::encode($bad)).'.json');
        try {
            $store->publish($bad, $published);
            $this->fail('Expected a write failure');
        } catch (FileNotFoundException|RuntimeException $e) {
            $this->assertSame($published, $store->current());
        }
        $this->get('/llms.txt')->assertOk();
    }

    public function test_queue_batch_stages_each_page_privately(): void
    {
        Bus::fake();
        $this->artisan('atlas:generate --queue --full')->assertSuccessful();
        Bus::assertBatched(fn (PendingBatch $batch) => $batch->jobs->count() === 10 && $batch->jobs->every(fn ($job) => $job instanceof BuildPage && $job->tries === 3));
        $this->get('/llms.txt')->assertNotFound();
    }
}

class Mappable
{
    public function handle($request, $next)
    {
        return $next($request);
    }
}
