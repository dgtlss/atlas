<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Discovery;

use Dgtlss\Atlas\Preview\Reader;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

final class Builder
{
    public function __construct(private Catalogue $catalogue, private Store $store, private Reader $reader, private Indexes $indexes) {}

    public function start(array $flags): array
    {
        Reader::origin();
        $sources = $this->catalogue->collect();
        $base = $this->store->current();
        $old = $this->store->read($base);
        $plan = ['base' => $base, 'flags' => $flags, 'sources' => $sources, 'config' => $this->configHash()];
        if ($flags['queue'] && $sources) {
            $id = bin2hex(random_bytes(16));
            $path = $this->store->directory().'/build-'.$id;
            $this->store->ensureDirectory($path);
            $this->store->write($path.'/plan.json', Store::encode($plan));
            $jobs = array_map(fn ($i) => new BuildPage($id, $i), array_keys($sources));
            $batch = Bus::batch($jobs)->name('Atlas '.$id)->then(static function () use ($id) {
                Bus::dispatch(new PublishBatch($id));
            })->dispatch();

            return [true, ['Queued Atlas batch '.$batch->id]];
        }
        $results = [];
        $bytes = 0;
        foreach ($sources as $source) {
            $result = $this->page($source, $flags, $old);
            $bytes += strlen($result['page']['body'] ?? '');
            if ($bytes > $flags['max_bytes']) {
                throw new RuntimeException('Source byte limit exceeded.');
            }
            $results[] = $result;
        }

        return $this->finish($plan, $results, $old);
    }

    private function configHash(): string
    {
        $routes = [];
        foreach (app('router')->getRoutes() as $route) {
            if (isset($route->defaults['_atlas']['discovery'])) {
                $routes[] = [$route->getName(), $route->uri(), $route->methods(), $route->defaults['_atlas']];
            }
        }

        return hash('sha256', Store::encode([config('app.url'), config('atlas'), $routes]));
    }

    public function queued(string $id, ?int $index): void
    {
        $dir = $this->store->directory().'/build-'.$id;
        $plan = File::json($dir.'/plan.json');
        if ($plan['config'] !== $this->configHash() || $this->store->current() !== $plan['base']) {
            throw new RuntimeException('Stale Atlas batch.');
        }
        $old = $this->store->read($plan['base']);
        if ($index !== null) {
            $result = $this->page($plan['sources'][$index], $plan['flags'], $old);
            if (isset($result['error']) && ($plan['flags']['strict'] || $result['required'] || $result['retry'])) {
                throw new RuntimeException($result['error']);
            }
            $this->store->write("$dir/$index.json", Store::encode($result));

            return;
        }
        if ($this->catalogue->collect() !== $plan['sources']) {
            throw new RuntimeException('Catalogue changed during build.');
        }
        $results = [];
        $bytes = 0;
        foreach ($plan['sources'] as $i => $source) {
            $result = File::json("$dir/$i.json");
            $bytes += strlen($result['page']['body'] ?? '');
            if ($bytes > $plan['flags']['max_bytes']) {
                throw new RuntimeException('Source byte limit exceeded.');
            }
            $results[] = $result;
        }
        [, $messages] = $this->finish($plan, $results, $old);
        logger()->info('Atlas published', $messages);
        File::deleteDirectory($dir);
    }

    private function page(array $source, array $flags, array $old): array
    {
        $name = $source['route'] ?? '(unnamed)';
        $required = $source['required'] ?? false;
        try {
            $settings = $this->catalogue->approved($source, $flags['full']);
            $required = $required || ($settings['required'] ?? false);
            $params = $source['params'] ?? [];
            ksort($params);
            $locale = $settings['locale'] ?? null;
            $sourceKey = hash('sha256', Store::encode([$name, $params, $locale]));
            $previous = $flags['incremental'] ? ($old['pages'][$old['sources'][$sourceKey] ?? ''] ?? null) : null;
            $data = $this->reader->read($name, $params, 'markdown', $locale, $previous);
            if ($data['warnings']) {
                throw new RuntimeException(implode(' ', $data['warnings']));
            }
            if (strlen($data['body']) > $flags['max_bytes']) {
                throw new \LengthException('Page byte limit exceeded.');
            }
            $url = $data['url'];
            $key = $url.' ['.$data['locale'].']';
            $static = $settings['static'] ? 'atlas/pages/'.hash('sha256', $key).'.md' : null;
            $page = [
                'route' => $name, 'url' => $url, 'locale' => $data['locale'], 'href' => $static ? rtrim(config('app.url'), '/').'/'.$static : $data['href'],
                'static' => $static, 'full' => $settings['full'], 'curated' => $settings['curated'] ?? true,
                'group' => $settings['group'] ?? 'Pages', 'title' => $settings['title'] ?? $data['title'] ?? $name, 'description' => $settings['description'] ?? '',
                'root' => $data['root'], 'source_title' => $data['title'] ?? null, 'fingerprint' => $data['fingerprint'] ?? null, 'body' => $data['body'],
            ];

            return ['page' => $page, 'key' => $key, 'source' => $sourceKey, 'reused' => $data['reused'] ?? false];
        } catch (\LengthException $e) {
            throw $e;
        } catch (Throwable $e) {
            return ['error' => "$name: ".$e->getMessage(), 'required' => $required, 'retry' => $e->getCode() >= 500 || $e->getCode() === 429];
        }
    }

    private function finish(array $plan, array $results, array $old): array
    {
        $flags = $plan['flags'];
        $pages = $messages = $sources = [];
        $reused = $bytes = 0;
        $failed = false;
        foreach ($results as $result) {
            if (isset($result['error'])) {
                $messages[] = 'Skipped '.$result['error'];
                if ($flags['strict'] || $result['required']) {
                    $failed = true;
                }

                continue;
            }
            $key = $result['key'];
            if (isset($pages[$key])) {
                $messages[] = "Skipped duplicate $key";
                if ($pages[$key] !== $result['page']) {
                    throw new RuntimeException("Conflicting duplicate $key");
                }

                continue;
            }
            $pages[$key] = $result['page'];
            if ($flags['dry-run']) {
                $scope = $pages[$key]['full'] ? 'full' : 'link only';
                $messages[] = "Approved $key ($scope) ".$pages[$key]['href'];
            }
            $bytes += strlen($pages[$key]['body']);
            if ($bytes > $flags['max_bytes']) {
                throw new RuntimeException('Source byte limit exceeded.');
            }
            $sources[$result['source']] = $key;
            if ($result['reused']) {
                $reused++;
            }
        }
        if ($failed) {
            throw new RuntimeException(implode("\n", $messages));
        }
        ksort($pages, SORT_STRING);
        ksort($sources);
        [$files,$stats] = $this->indexes->render($pages, $flags);
        $snapshot = compact('pages', 'sources', 'files');
        foreach ($pages as $key => $page) {
            if (! isset($old['pages'][$key])) {
                $messages[] = "Added $key";
            } elseif ($page !== $old['pages'][$key]) {
                $messages[] = "Changed $key";
            }
        }
        foreach (array_diff_key($old['pages'], $pages) as $key => $page) {
            $messages[] = "Withdrawn $key";
        }
        $drift = $snapshot !== $old;
        $messages[] = count($pages)." pages, $reused reused, $stats";
        if (! $flags['check'] && ! $flags['dry-run']) {
            $messages[] = 'Published '.$this->store->publish($snapshot, $plan['base']);
        } elseif ($drift) {
            $messages[] = 'Generation differs from the published snapshot.';
        }

        return [! $flags['check'] || ! $drift, $messages];
    }
}
