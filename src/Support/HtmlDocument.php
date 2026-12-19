<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Support\Str;
use InvalidArgumentException;

class HtmlDocument
{
    private DOMDocument $dom;

    private DOMXPath $xpath;

    private ?DOMElement $root = null;

    public string $selector = 'fragment';

    public array $warnings = [];

    public function __construct(string $html, array $options = [], ?string $base = null)
    {
        $this->dom = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        try {
            $this->dom->loadHTML('<?xml encoding="UTF-8">'.($html ?: '<body></body>'), LIBXML_NONET | LIBXML_HTML_NODEFDTD);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $this->xpath = new DOMXPath($this->dom);
        $remove = ['//script', '//style', '//noscript', '//template', '//svg', '//*[@data-atlas-ignore]'];
        foreach ($options['exclude'] ?? [] as $selector) {
            $remove[] = self::expression($selector);
        }
        foreach ($this->xpath->query(implode(' | ', $remove)) as $node) {
            $node->parentNode?->removeChild($node);
        }
        $explicit = $options['include'] ?? null;
        foreach ($explicit !== null ? [$explicit] : ['main', 'article', 'body'] as $selector) {
            $node = $this->xpath->query(self::expression($selector))->item(0);
            if ($node instanceof DOMElement) {
                $this->root = $node;
                $this->selector = $selector;
                break;
            }
        }
        if (! $this->root && $explicit !== null) {
            $this->warnings[] = "No content matched $explicit.";
            $this->selector = $explicit;
        }
        if ($base && $this->root) {
            foreach ($this->xpath->query('.//a[@href] | .//img[@src]', $this->root) as $node) {
                $attr = $node->nodeName === 'img' ? 'src' : 'href';
                $value = trim($node->getAttribute($attr));
                try {
                    $uri = UriResolver::resolve(new Uri($base), new Uri($value));
                    if (in_array($uri->getScheme(), ['http', 'https', 'mailto', 'tel'], true)) {
                        $node->setAttribute($attr, (string) $uri);
                    } else {
                        $node->removeAttribute($attr);
                    }
                } catch (InvalidArgumentException) {
                    $node->removeAttribute($attr);
                }
            }
        }
    }

    public static function expression(string $selector): string
    {
        if (! preg_match('/^([.#]?)([a-zA-Z0-9_-]+)$/D', $selector, $m)) {
            throw new InvalidArgumentException("Invalid Atlas selector $selector");
        }

        return match ($m[1]) {
            '#' => "//*[@id='$m[2]']",
            '.' => "//*[contains(concat(' ',normalize-space(@class),' '),' $m[2] ')]",
            default => preg_match('/^[a-zA-Z]/', $selector) ? '//'.strtolower($selector) : throw new InvalidArgumentException('Invalid tag name'),
        };
    }

    public function title(): ?string
    {
        $title = trim($this->xpath->evaluate('string((//title)[1])'));
        if ($title === '' && $this->root) {
            $title = trim($this->xpath->evaluate('string((.//h1)[1])', $this->root));
        }

        return $title !== '' ? $title : null;
    }

    public function primaryHtml(): string
    {
        $html = '';
        if ($this->root) {
            foreach ($this->root->childNodes as $child) {
                $html .= $this->dom->saveHTML($child);
            }
        }

        return trim($html);
    }

    public function primaryText(): string
    {
        if (! $this->root) {
            return '';
        }
        $blocks = [];
        foreach ($this->xpath->query('.//text()', $this->root) as $node) {
            $v = $this->cleanText($node->nodeValue);
            if ($v !== '') {
                $blocks[] = $v;
            }
        }

        return implode(' ', $blocks);
    }

    public function headings(): array
    {
        if (! $this->root) {
            return [];
        }
        $list = [];
        $taken = [];
        $nodes = $this->xpath->query('.//*[self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6]', $this->root);
        foreach ($nodes as $node) {
            if ($node->hasAttribute('id')) {
                $taken[$node->getAttribute('id')] = true;
            }
        }
        foreach ($nodes as $node) {
            $text = $this->cleanText($node->textContent);
            if ($text === '') {
                continue;
            }
            $id = $node->getAttribute('id');
            if ($id === '') {
                $id = $stem = Str::slug($text) ?: 'section';
                for ($i = 2; isset($taken[$id]); $i++) {
                    $id = $stem.'-'.$i;
                }
            }
            $taken[$id] = true;
            $list[] = ['level' => (int) substr($node->tagName, 1), 'text' => $text, 'id' => $id];
        }

        return $list;
    }

    public function summary(): string
    {
        $p = $this->root ? $this->xpath->evaluate('string((.//p)[1])', $this->root) : '';

        return Str::limit($this->cleanText($p) ?: $this->primaryText(), 220, '...');
    }

    protected function cleanText(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
