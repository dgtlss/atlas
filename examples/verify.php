<?php

declare(strict_types=1);

use Dgtlss\Atlas\Discovery\Store;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Symfony\Component\Process\Process;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
set_exception_handler(function (Throwable $e): never {
    fwrite(STDERR, $e->getMessage().PHP_EOL);
    exit(1);
});

function atlasCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
}

function atlasGet(string $url): string
{
    global $kernel;
    if (str_starts_with($url, '/')) {
        $url = rtrim(config('app.url'), '/').$url;
    }
    $response = $kernel->handle(Request::create($url, 'GET', [], [], [], ['HTTP_ACCEPT' => '*/*']));
    atlasCheck($response->getStatusCode() === 200, "GET failed for $url");

    return $response->getContent();
}

$index = atlasGet('/llms.txt');
preg_match_all('/\]\(<([^>]+)>\)/', $index, $urls);
atlasCheck(count($urls[1]) === 4, 'Expected exactly four approved pages.');
foreach ($urls[1] as $url) {
    atlasCheck(str_starts_with(atlasGet($url), '---'), "Missing Markdown at $url");
}
$command = new Process([PHP_BINARY, 'artisan', 'atlas:preview', 'guide', '--stats']);
$command->mustRun();
$body = atlasGet('/guide?atlas=markdown');
atlasCheck($body === $command->getOutput(), 'Preview bytes differ.');
atlasCheck(json_decode($command->getErrorOutput(), true, 512, JSON_THROW_ON_ERROR)['bytes'] === strlen($body), 'Incorrect byte count.');
atlasCheck(str_contains(atlasGet('/llms-full.txt'), $body), 'Combined page differs.');
atlasCheck(! str_contains(atlasGet('/sitemap.md'), '/draft'), 'Draft in sitemap.');
$store = app(Store::class);
atlasCheck($store->current() !== null, 'Missing snapshot.');
echo "Verified every index link and the HTML-to-Markdown preview and publication path.\n";
