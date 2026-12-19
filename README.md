# Atlas

Serve a Laravel page as HTML, Markdown or JSON from one named route. Preview the exact response locally and optionally publish a collection of public pages for readers and tools.

| Laravel | PHP tested | Testbench |
| --- | --- | --- |
| 12 | 8.3, 8.4, 8.5 | 10 |
| 13 | 8.4, 8.5 | 11 |

This branch contains the v2 candidate, including the planned 2.1 additions. See the [upgrade guide](docs/upgrade.md), [publishing guide](docs/publishing.md) and [working example](examples/README.md).

## First page

After the stable tag is available, install with `composer require dgtlss/atlas:^2.0`. For a local checkout before release, use the [sample consumer](examples/README.md). Laravel discovers the service provider automatically. Run `php artisan vendor:publish --tag=atlas-config` to customise the defaults.

```php
use Illuminate\Support\Facades\Route;

Route::get('/guide', fn () => view('guide'))
    ->name('guide')
    ->atlas([
        'extract' => ['include' => '#guide', 'exclude' => ['.feedback']],
        'metadata' => ['section' => 'docs'],
    ]);
```

```html
<main id="guide">
    <h1>Installation</h1>
    <p>Install the package using Composer.</p>
    <div data-atlas-ignore>Site controls</div>
</main>
```

| Request | Response |
| --- | --- |
| `GET /guide` | Original HTML |
| `GET /guide?atlas=markdown` | Markdown with frontmatter |
| `GET /guide?atlas=json` | JSON with `title`, `url`, `content`, `summary`, `headings` and `metadata` |
| `GET /guide` with `Accept: text/markdown` | The same Markdown representation |
| `HEAD /guide?atlas=json` | JSON headers and no body |

The `atlas` middleware alias also works without the macro. Use `formats` on a route or `default_formats` globally. Only Markdown and JSON are enabled by default. Add `text` for plain text or `jsonl` for one newline-terminated JSON object per response. Their media types are `text/plain` and `application/x-ndjson`.

### Negotiation and headers

A valid scalar query selection wins. Change `query_parameter` on a route, set it to `false` for header-only selection or disable it globally with `negotiation.allow_query_parameter`. The canonical URL keeps all other query values. Array and unavailable selections fall through to `Accept`. Disable header negotiation with `negotiation.accept_header`.

The preferred explicit machine type must beat HTML after quality and specificity are considered. HTML wins an equal explicit preference. Equally preferred machine types follow client order. Zero-weight types and wildcards alone cannot select a machine format. Unsupported input keeps the original response.

Eligible responses vary on `Accept`. Atlas preserves status, cookies, existing links and application headers, and drops stale body validators, digests and lengths on conversion. Machine responses have `X-Atlas-Format`, `X-Atlas-Source-URL` and a canonical `Link` by default. Writes, redirects, errors, streams, downloads, partial, encoded and bodyless responses pass through. A presenter may handle non-HTML input. Restrict all Atlas functionality with `enabled` or `allowed_environments`.

### Extraction and rendering

The default converter uses an explicit include selector or the first available `main`, `article` or `body`. A missing explicit root returns empty content with a diagnostic. Use one tag, `#id` or `.class` for `extract.include` and a list for `extract.exclude`. Scripts, styles, templates and `data-atlas-ignore` subtrees are removed. A document title takes priority over the first content heading. Relative links resolve against the canonical URL. Set `metadata.include_frontmatter` to `false` for just the Markdown body.

Use `presenter => Guide::class` on the route to supply content directly.

```php
use Dgtlss\Atlas\AtlasDocument;
use Dgtlss\Atlas\Contracts\DocumentPresenter;
use Dgtlss\Atlas\Support\AtlasContext;

final class Guide implements DocumentPresenter
{
    public function present(AtlasContext $context): AtlasDocument
    {
        return new AtlasDocument(
            title: 'Installation',
            url: $context->url(),
            content: "# Installation\n\nRun Composer.",
            summary: 'Run Composer.',
            metadata: $context->metadata(),
            locale: app()->getLocale(),
            text: 'Installation. Run Composer.',
        );
    }
}
```

A `DocumentPresenter` takes precedence over `AtlasPresenter`, which takes precedence over route-specific `markdown_transformer` and `json_transformer` or the defaults in `transformers`. The v1 methods `toMarkdown` and `toJson` still receive `AtlasContext`. A presenter explicitly requests extraction with `$context->document()`. Custom Markdown is final content, so use absolute links for combined publications. Supply `text` for a plain-text alternative. A document's `content` is the fallback for missing text.

Register a renderer in `config/atlas.php` and add its key to `formats`. Its class must implement `Dgtlss\Atlas\Contracts\Renderer` with `render(AtlasDocument $document): string`.

```php
'renderers' => [
    'outline' => ['type' => 'text/x-outline', 'renderer' => App\Atlas\Outline::class],
],
```

Renderer names and media types must be unique. The built-ins and HTML are reserved.

### Payload cache

The controller and access checks still run on every request. Caching saves conversion work. It starts disabled. A route can use `cache => true`, a positive integer TTL or an array.

```php
->atlas(['cache' => [
    'enabled' => true,
    'ttl' => 900,
    'scope' => 'public',
    'vary' => ['locale', 'header:X-Tenant'],
    'version' => 'guide-3',
]])
```

`public` requires explicit public cache policy. The default `anonymous` scope accepts Laravel's implicit `no-cache, private` response on an opted-in route. Choose `public` if an application sets that same value deliberately. Signed-in users, credentials, cookies, `no-store` and `Vary: *` bypass payload reuse. Leave caching disabled for personalised content.

The v2 key includes canonical URL, source bytes, format, locale, metadata, settings and response variation. Add headers for tenancy or other request inputs. Bump the route's `cache.version` to invalidate its entries. A presenter can also implement `Dgtlss\Atlas\Contracts\CacheRevision::revision(AtlasContext $context): ?string` to include an external data revision or return `null` to bypass reuse.

## Inspect a route

```sh
php artisan atlas:routes
php artisan atlas:doctor
php artisan atlas:preview guide --stats
php artisan atlas:preview docs.show --param=locale=en --param=slug=routing --format=json
php artisan atlas:preview guide --max-tokens=2500 > guide.md
```

Preview makes an anonymous GET through Laravel for a named local Atlas route. It accepts route parameters, an optional `--locale` and a format including `html`. It never follows redirects. Preview writes the body to stdout, statistics and errors to stderr, and exits nonzero for denied requests, missing parameters, unsupported formats or exceeded budgets. `--report` returns a single JSON report containing the body. Like any GET, preview runs application code. Use side-effect-free controllers.

The default estimate counts four Unicode characters per token, rounded up. Override the container binding for `Dgtlss\Atlas\Contracts\TokenEstimator` to provide `count(string $content): int` and `label(): string`. For model-specific counts install `yethee/tiktoken:^1.1` and pass `--model=gpt-4o` or `--model=gpt-4`. The library fetches the encoding vocabulary on first use and caches it locally. It processes page content locally. Set `TIKTOKEN_CACHE_DIR` to a preloaded directory for offline use.

## Compare formats locally

On a local development machine, set `preview.enabled` to `true` and define a `viewAtlas` gate for authorised developers. For example, use `Gate::define('viewAtlas', fn (User $user) => $user->is_admin)` if your user model has that permission. Sign in and open `/_atlas`. The default middleware is `web`, `auth` and `can:viewAtlas`. The controller also checks the environment and permission at runtime.

Each pane can show escaped HTML source, Markdown or JSON. The preview uses isolated PHP CLI processes to avoid carrying the viewer's authenticated session into a page request. It requires a working PHP CLI and permission to start local processes. Use the command directly if your environment disables subprocesses.

## Publish a collection

Atlas starts with discovery disabled. The [publishing guide](docs/publishing.md) covers route approvals, dynamic providers, generated files, model budgets, queues, Columbus and withdrawals. Review `php artisan atlas:generate --dry-run` before publishing.
