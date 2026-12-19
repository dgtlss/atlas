<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Discovery;

use Illuminate\Support\Facades\File;
use RuntimeException;

final class Store
{
    public function directory(): string
    {
        $path = config('atlas.discovery.path');
        if (! is_string($path) || ! str_starts_with($path, DIRECTORY_SEPARATOR) || str_contains($path, '..')) {
            throw new RuntimeException('Use an absolute private discovery path.');
        }
        $ancestor = rtrim($path, '/');
        if ($ancestor === '' || is_link($ancestor.'/atlas-v2')) {
            throw new RuntimeException('Use a dedicated private directory for Atlas.');
        }
        $suffix = '';
        while ($ancestor && ! file_exists($ancestor)) {
            $suffix = '/'.basename($ancestor).$suffix;
            $ancestor = dirname($ancestor);
        }
        $root = realpath($ancestor).$suffix;
        $public = realpath(public_path()) ?: public_path();
        $shared = realpath(storage_path('app/public')) ?: storage_path('app/public');
        if (! $root || $root === '/' || str_starts_with($root.'/', $public.'/') || str_starts_with($root.'/', $shared.'/') || (file_exists($root) && ! is_dir($root))) {
            throw new RuntimeException('Discovery path must be a private directory outside public/.');
        }

        return $root.'/atlas-v2';
    }

    public function current(): ?string
    {
        $path = $this->directory().'/current';
        if (! file_exists($path)) {
            return null;
        }
        $id = trim(File::get($path));
        if (! preg_match('/^[a-f0-9]{64}$/D', $id)) {
            throw new RuntimeException('Invalid Atlas generation pointer.');
        }

        return $id;
    }

    public function read(?string $id): array
    {
        if (! $id) {
            return ['pages' => [], 'files' => []];
        }
        $data = File::get($this->directory().'/'.$id.'.json');
        if (! hash_equals($id, hash('sha256', $data))) {
            throw new RuntimeException('Atlas snapshot checksum mismatch.');
        }

        return json_decode($data, true, 512, JSON_THROW_ON_ERROR);
    }

    public function publish(array $snapshot, ?string $expected): string
    {
        $dir = $this->directory();
        $this->ensureDirectory($dir);
        $data = self::encode($snapshot);
        $id = hash('sha256', $data);
        $lock = fopen($dir.'/publish.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX)) {
            throw new RuntimeException('Cannot lock Atlas destination.');
        }
        try {
            if ($this->current() !== $expected) {
                throw new RuntimeException('Another build published first. Rebuild against the new generation.');
            }
            $file = $dir.'/'.$id.'.json';
            if (! file_exists($file)) {
                $this->write($file, $data);
            }
            $this->read($id);
            $this->write($dir.'/current', $id);

            return $id;
        } finally {
            fclose($lock);
        }
    }

    public function ensureDirectory(string $path): void
    {
        // Concurrent first builds may create the parent between the check and mkdir.
        if (! is_dir($path) && ! File::makeDirectory($path, 0700, true, true) && ! is_dir($path)) {
            throw new RuntimeException('Cannot create Atlas staging directory.');
        }
    }

    public function write(string $path, string $data): void
    {
        $tmp = $path.'.'.bin2hex(random_bytes(8)).'.tmp';
        try {
            if (file_put_contents($tmp, $data) !== strlen($data) || ! rename($tmp, $path)) {
                throw new RuntimeException('Cannot write Atlas generation.');
            }
        } finally {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
    }

    public static function encode(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
