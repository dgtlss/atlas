<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Discovery;

use Dgtlss\Atlas\Preview\Tokens;
use RuntimeException;

final class Indexes
{
    public function __construct(private Tokens $tokens) {}

    private function escape(string $text): string
    {
        return addcslashes(trim(preg_replace('/\s+/u', ' ', $text)), '\\[]()<>*_#|'.chr(96));
    }

    public function render(array $pages, array $flags): array
    {
        $title = $this->escape(config('atlas.discovery.title', config('app.name')));
        $intro = $this->escape(config('atlas.discovery.intro', ''));
        $index = "# $title\n".($intro !== '' ? "\n> $intro\n" : '');
        $map = "# $title — Sitemap\n";
        $full = '';
        $groups = $files = [];
        foreach ($pages as $page) {
            $label = $this->escape($page['title']);
            $description = $this->escape($page['description']);
            $href = str_replace(['<', '>', ' '], ['%3C', '%3E', '%20'], $page['href']);
            $url = $page['url'];
            $link = "[$label](<$href>)";
            if ($page['curated']) {
                $groups[$page['group']][] = "- $link".($description !== '' ? ": $description" : '');
            }
            $map .= "\n- $link · [HTML](<$url>) · ".$this->escape($page['locale']);
            if ($page['full']) {
                $full .= "\n\n---\n\n## $label\n\nSource: <$url>\n\n".$page['body'];
                if ($page['static']) {
                    $files[$page['static']] = $page['body'];
                }
            }
        }
        ksort($groups, SORT_STRING);
        foreach ($groups as $group => $links) {
            $index .= "\n## ".$this->escape((string) $group)."\n\n".implode("\n", $links)."\n";
        }
        $files['llms.txt'] = $index;
        $files['sitemap.md'] = $map."\n";
        if ($full !== '') {
            $files['llms-full.txt'] = "# $title".$full."\n";
        }
        $estimator = $this->tokens->estimator($flags['model'] ?? null);
        $bytes = $count = 0;
        foreach ($files as $content) {
            $bytes += strlen($content);
            if ($bytes > $flags['max_bytes']) {
                throw new RuntimeException('Output byte limit exceeded.');
            }
            $count += $estimator->count($content);
            if ($count > $flags['max_tokens']) {
                throw new RuntimeException('Output token limit exceeded.');
            }
        }

        return [$files, "$bytes bytes, $count tokens (".$estimator->label().')'];
    }
}
