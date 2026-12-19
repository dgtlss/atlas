<?php

declare(strict_types=1);
use Dgtlss\Atlas\Transformers\DefaultJsonTransformer;
use Dgtlss\Atlas\Transformers\DefaultMarkdownTransformer;

return [
    'enabled' => env('ATLAS_ENABLED', true),

    'allowed_environments' => null,

    'default_formats' => ['markdown', 'json'],

    'renderers' => [],
    'extract' => ['include' => null, 'exclude' => []],
    'preview' => ['enabled' => false, 'middleware' => ['web', 'auth', 'can:viewAtlas']],
    'discovery' => [
        'enabled' => false,
        'path' => storage_path('app/private/atlas'),
        'title' => env('APP_NAME', 'Documentation'),
        'intro' => '',
        'providers' => [],
        'max_pages' => 500,
        'max_bytes' => 5000000,
        'max_tokens' => 1000000,
    ],

    'negotiation' => [
        'accept_header' => true,
        'allow_query_parameter' => true,
        'query_parameter' => 'atlas',
    ],

    'metadata' => [
        'include_frontmatter' => true,
        'defaults' => [],
    ],

    'headers' => [
        'canonical' => true,
        'links' => false,
        'source_url' => true,
    ],

    'cache' => [
        'enabled' => false,
        'store' => null,
        'ttl' => 600,
        'version' => '1',
        'scope' => 'anonymous',
        'vary' => ['locale'],
    ],

    'transformers' => [
        'markdown' => DefaultMarkdownTransformer::class,
        'json' => DefaultJsonTransformer::class,
    ],
];
