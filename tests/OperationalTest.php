<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Tests;

use Dgtlss\Atlas\AtlasManager;
use Dgtlss\Atlas\Http\PreviewController;
use Dgtlss\Atlas\Preview\Routes;
use Dgtlss\Atlas\Tests\Fixtures\CountingMarkdownTransformer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class OperationalTest extends TestCase
{
    public function test_public_scope_and_version_are_explicit(): void
    {
        CountingMarkdownTransformer::$count = 0;
        config(['atlas.cache.scope' => 'public']);
        $this->get('/cached?atlas=markdown')->assertOk();
        $this->get('/cached?atlas=markdown')->assertOk();
        $this->assertSame(2, CountingMarkdownTransformer::$count);
        $this->app['router']->get('/public', fn () => response('Source')->setPublic())->atlas([
            'cache' => true, 'markdown_transformer' => CountingMarkdownTransformer::class,
        ]);
        $this->get('/public?atlas=markdown')->assertOk();
        $this->get('/public?atlas=markdown')->assertOk();
        $this->assertSame(3, CountingMarkdownTransformer::$count);
        config(['atlas.cache.version' => 'next']);
        $this->get('/public?atlas=markdown')->assertOk();
        $this->assertSame(4, CountingMarkdownTransformer::$count);
    }

    public function test_local_comparison_enforces_runtime_guards(): void
    {
        config(['atlas.preview.enabled' => true]);
        foreach (['production' => 404, 'local' => 403] as $env => $status) {
            $this->app->detectEnvironment(fn () => $env);
            try {
                app(PreviewController::class)(Request::create('/_atlas'), app(Routes::class), app(AtlasManager::class));
                $this->fail('Expected preview denial');
            } catch (HttpExceptionInterface $e) {
                $this->assertSame($status, $e->getStatusCode());
            }
        }
    }

    public function test_bad_configuration_is_diagnosed_without_writes(): void
    {
        $this->app['router']->get('/broken', fn () => response('Source'))->name('broken')->atlas([
            'presenter' => 'MissingPresenter', 'cache' => ['store' => 'unknown'], 'formats' => ['json'], 'discovery' => [],
        ]);
        $this->app['router']->get('/llms.txt', fn () => 'reserved');
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->assertSame(1, Artisan::call('atlas:doctor'));
        $issues = Artisan::output();
        foreach (['invalid presenter', 'invalid cache', 'cannot publish Markdown', 'Route conflicts'] as $message) {
            $this->assertStringContainsString($message, $issues);
        }
    }

    public function test_named_parameters_and_route_shadowing(): void
    {
        $this->app['router']->get('/doc/secret', fn () => response('Confidential'));
        $this->app['router']->get('/doc/{slug}', fn (string $slug) => response('<h1>'.e($slug).'</h1>'))->name('doc')->atlas();
        $this->app['router']->getRoutes()->refreshNameLookups();
        foreach (['', ' --param=slug=secret', ' --param=slug=ok --param=extra=x'] as $args) {
            $this->assertSame(1, Artisan::call('atlas:preview doc'.$args));
            $this->assertStringNotContainsString('Confidential', Artisan::output());
        }
        $this->assertSame(0, Artisan::call('atlas:preview doc --param=slug=ok --report'));
        $this->assertSame('http://localhost/doc/ok', json_decode(Artisan::output(), true)['url']);
    }

    public function test_accept_disabled_and_existing_case_insensitive_vary(): void
    {
        $this->app['router']->get('/token', fn () => response('Body')->header('Vary', 'aCcEpT'))->atlas();
        $this->get('/token?atlas=json')->assertHeader('Vary', 'aCcEpT');
        config(['atlas.negotiation.accept_header' => false]);
        $this->get('/page', ['Accept' => 'application/json'])->assertHeaderMissing('Vary')->assertHeaderMissing('X-Atlas-Format');
        $this->get('/page?atlas=json')->assertHeaderMissing('Vary')->assertJsonPath('title', 'Atlas Docs');
    }
}
