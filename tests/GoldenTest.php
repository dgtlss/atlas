<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Tests;

final class GoldenTest extends TestCase
{
    public function test_article_snapshots(): void
    {
        $root = __DIR__.'/Fixtures/pages';
        foreach (['article', 'sidebar', 'translation', 'fragment', 'code'] as $name) {
            $file = $name === 'article' ? dirname(__DIR__).'/examples/guide.html' : "$root/$name.html";
            $this->app['router']->get('/fixtures/'.$name, fn () => response(file_get_contents($file)))->name("fixtures.$name")->atlas(['extract' => ['exclude' => ['.sidebar']]]);
            foreach (['markdown' => 'md', 'json' => 'json'] as $format => $ext) {
                $bytes = $this->get("/fixtures/$name?atlas=$format")->assertOk()->getContent();
                $expected = "$root/$name.$ext";
                if (getenv('UPDATE_ATLAS_FIXTURES') === '1') {
                    file_put_contents($expected, $bytes."\n");
                }
                $this->assertStringEqualsFile($expected, $bytes."\n");
            }
        }
    }
}
