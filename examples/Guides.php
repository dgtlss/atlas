<?php

namespace App;

use Dgtlss\Atlas\Contracts\PageProvider;

final class Guides implements PageProvider
{
    public function pages(): iterable
    {
        foreach (['en', 'fr'] as $locale) {
            yield [
                'route' => 'docs.show', 'params' => ['locale' => $locale, 'slug' => 'routing'],
                'locale' => $locale, 'title' => "Routing ($locale)", 'published' => true,
            ];
        }
    }
}
