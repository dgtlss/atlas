<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Http;

use Dgtlss\Atlas\AtlasManager;
use Dgtlss\Atlas\Discovery\Store;
use Illuminate\Http\Request;

final class IndexController
{
    public function __invoke(Request $request, AtlasManager $atlas, Store $store)
    {
        abort_unless($atlas->enabled() && config('atlas.discovery.enabled') === true, 404);
        $key = $request->path();
        $file = $store->read($store->current())['files'][$key] ?? null;
        abort_if($file === null, 404);
        $type = str_ends_with($key, '.md') ? 'text/markdown' : 'text/plain';

        return response($file, 200, [
            'Content-Type' => $type.'; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=0, must-revalidate',
        ])->setEtag(hash('sha256', $file));
    }
}
