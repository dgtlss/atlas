# Atlas 2.0 release plan

**Goal** — A Laravel developer can serve a page as HTML, Markdown or JSON, preview what a client will receive and publish an approved collection of public pages. All three ways of accessing the content use the same extraction and rendering rules.

## Why a major release

Today `AtlasManager` handles route options, negotiation, payload caching, presentation and headers. A command that generates a site index would otherwise need to reproduce those decisions. Split those responsibilities and introduce one document model shared by HTTP, preview and publishing. Use the major version to correct observable differences in what clients receive and how cached responses are reused.

| Decision | Proposed v2.0 behaviour | Impact on a v1 application |
| --- | --- | --- |
| Runtime | Target PHP 8.3+ with Laravel 12 and PHP 8.4+ with Laravel 13. Test compatible combinations through PHP 8.5. | Projects on Laravel 10 or 11 stay on 1.x until upgraded. This is a proposed support policy, not an extraction requirement. |
| HTTP | Negotiate GET and HEAD only. A valid query override still wins. Honour explicit HTML preferences and rejected media types. | Move any reliance on transformed writes to a dedicated read route. Mixed Accept headers may return HTML where v1 returned JSON. |
| Extraction | Select one content root for body, summary and headings. | Review snapshots where navigation, headers or footers previously appeared. |
| Cache | Use a fresh v2 namespace, explicit scope and representation-specific validators. Bypass shared payload caching for personalised responses by default. | Review TTL-only entries and expect a cold cache. No application-wide flush. |
| Public API | Keep `->atlas()`, the middleware alias, existing query URLs, JSON keys and frontmatter. Adapt v1 presenters and transformers at the boundary. | Existing custom implementations can migrate independently. Document differences for subclasses of internal manager methods. |
| Discovery | Require both global enablement and per-source approval. Full-text publication is a separate permission. | Installing or upgrading never publishes a page or registers a public index automatically. |

**Suggested first deliverable** — One article fixture should return equivalent content through a browser request, a CLI preview and a generated file. Prove this before building bulk discovery. No hosted service, database migration or AI provider is required for the core package.

## Baseline and reproduced issues

Reviewed `main` at `8d6f9de`, identical to the published `v1.0.0` tag. Composer validation passed. All 17 tests and 87 assertions passed with the locked Laravel 12.54.1 dependencies on PHP 8.5.14. They also passed with Laravel 13.48.0 and Testbench 11.4.1 on PHP 8.4.29 in an isolated copy after allowing stable Testbench 11. These were checks of the current code, not certification of the proposed v2 release.

Additional local Testbench probes produced the following results. Turn each into a regression test before changing behaviour.

| Input or setup | v1.0.0 observation | Target for 2.0 |
| --- | --- | --- |
| `Accept: text/html, application/json;q=0.2` | JSON on both versions | HTML |
| `Accept: text/markdown;q=0` | Markdown on 12, HTML on 13 | HTML on both |
| `Accept: */*;q=1, application/json;q=0.3` | Unrequested Markdown on both | HTML |
| `?atlas[]=json` | HTTP 500 on both | Ignore non-scalar input and continue negotiation |
| HTML and transformed responses | No `Vary: Accept`. Transformed JSON retained an HTML ETag. | Preserve existing variation and use valid representation-specific headers |
| Navigation heading and paragraph before `main` | Menu entered the heading list and “News” became the summary | Derive all content fields from one selected subtree |
| Same URL with cache enabled and changed source HTML | First body returned again within TTL | Offer source-aware variation and clear invalidation semantics |
| `cache => ['ttl' => 900]` with caching off globally | Remained disabled | Keep opt-in explicit and document `enabled => true` |
| Chain `atlas()` calls to narrow two formats to JSON | Markdown stayed enabled | Replace list options, merge named options |

## 1. Make negotiation and caching predictable

Extract the format decision from `AtlasManager` and share it with preview. Keep the v1 order of valid query override, enabled Accept negotiation, then original response. Treat invalid, unavailable or array query values as absent. Preserve custom and disabled parameter names. Rank HTML alongside explicitly requested allowed formats, honour quality and specificity, and exclude zero-weight alternatives. Wildcards alone must never opt a client into a machine format. Use HTML as the tie-breaker when equally preferred, then client order for equal explicit machine formats. Preserve the v1 fallback for unsupported requests.

- In `TransformAtlasResponse`, merge `Accept` into `Vary` on eligible original and transformed responses whenever the header can affect selection. Preserve existing tokens case-insensitively, including `Vary: *`. Avoid changing uninvolved routes. See [RFC 9110 on Accept](https://www.rfc-editor.org/rfc/rfc9110.html#section-12.5.1) and [Vary](https://www.rfc-editor.org/rfc/rfc9110.html#section-12.5.5).
- Preserve application headers, cookies, canonical links and status codes. Remove stale body-specific validators, lengths, digests and encodings when rewriting. Skip partial, encoded and bodyless responses. Test HEAD against GET. Keep authentication and the original controller ahead of any payload cache lookup.
- Leave transformed caching disabled by default. Respect `no-store`, bypass personal responses by default and test separate users, languages, query parameters and tenants. Make explicit variation and cache versioning available to custom presenters. Include extraction settings, metadata and a source fingerprint by default. Permit a presenter to supply a revision key or bypass caching when output depends on other data. Document targeted invalidation.
- Correct repeated macro list merging, the README cache example and canonical URLs when the query override is disabled. Avoid enabling caching implicitly in existing apps.

**Acceptance** — Run the same request table across supported Laravel versions. Test HTML → Markdown → JSON → HTML with an existing `Vary: Accept-Language`, a custom presenter, a protected route and a non-Atlas route. No incorrect body, duplicated tokens or stale HTML validators.

## 2. Build a shared document and renderer API

Proposed internal flow for an opted-in route:

1. Resolve route options and the requested format. Run the existing Laravel middleware and controller exactly once. Leave ordinary browser responses alone except for necessary response headers.
2. Create an immutable `AtlasDocument` with a title, canonical URL, locale, summary, headings, content and metadata. Keep the HTTP request and original response in `AtlasContext`, outside the serialisable document.
3. Let a new document presenter supply structured content once. Otherwise extract from server-rendered HTML. Adapt v1 presenters and per-format transformers without reinterpreting a custom Markdown body as HTML. Specify and test precedence when both legacy and new hooks are configured.
4. Register renderers by format and media type. Ship Markdown and JSON, allow application-defined renderers, and reject ambiguous registrations. The JSON envelope retains its existing fields. New fields and renderers are opt-in.
5. Return a representation with bytes, media type and canonical URL. HTTP adds the correct headers. Preview reports statistics. Discovery consumes the final Markdown representation without a second conversion.

**Extraction rules**

Give `HtmlDocument` one cleaned root. Prefer an explicit selector, then the first `main`, then `article`, then `body`, with a fragment fallback. The current XPath union selects nodes in document order. Implement the priority as separate lookups. Keep the document title as a page-level override. Resolve relative links against the canonical page for combined documents so links still work away from their source.

- Add global and route-level include and exclude rules. Start with simple tag, ID and class selectors. Keep advanced rules in custom transformers. Support an explicit `data-atlas-ignore` subtree marker. Warn on a missing explicit root and never silently widen that selection to the full page.
- Share the default Markdown conversion between the Markdown response and JSON content. Scope headings, generated IDs, summary and text to the same cleaned root. Preserve code whitespace, Unicode, list structure, relative links and explicit anchors. Test repeated headings and malformed fragments.
- Preserve the v1 JSON fields, frontmatter switch, custom transformer signatures and presenter precedence. Keep extraction out of custom presenters unless they request the document through `AtlasContext`.

**Acceptance** — Golden Markdown and JSON fixtures for an article with site navigation, a docs page with a sidebar, a fragment, a multilingual page and a code-heavy page. A reader should see the same article in both formats.

## 3. Preview content, estimate size and diagnose configuration

Add local diagnostics before public publishing. Proposed command surface follows.

```sh
php artisan atlas:doctor
php artisan atlas:routes
php artisan atlas:preview docs.show --param=slug=installation --format=markdown
php artisan atlas:preview docs.show --param=slug=installation --format=json --stats
php artisan atlas:preview docs.show --param=slug=installation --max-tokens=2500
```

- Doctor reports invalid selectors, duplicate media types, missing presenters, conflicting output paths, unsupported cache settings and discovery sources that cannot produce Markdown. It must not publish files.
- List opted-in routes, allowed formats, query overrides and discovery eligibility. Resolve named local GET routes and explicit parameters. Run the normal middleware and controller as an anonymous request. Do not follow redirects, accept arbitrary remote URLs or bypass access checks.
- Write the actual response body to stdout and diagnostics to stderr. Include format, canonical URL, selected root, byte count, estimated tokens and warnings. Return nonzero for missing parameters, unavailable formats, denied or failed responses and exceeded budgets.
- Count the final representation including frontmatter. Label the default local heuristic as approximate, expose a replaceable estimator and make no external model calls. Keep estimates out of the existing JSON envelope by default.

**Acceptance** — Preview bytes match HTTP bytes for default and custom presenters. Denied routes yield no content. A fixed estimator makes threshold tests reproducible.

## 4. Publish opt-in discovery files

Keep transformation and publication separate. Only explicitly listed sources enter the public catalogue. A human can review a dry run before files are written.

```php
Route::get('/docs/install', InstallController::class)
    ->name('docs.install')
    ->atlas([
        'discovery' => ['title' => 'Installation', 'group' => 'Getting started', 'full' => false],
        'extract' => ['include' => '#guide', 'exclude' => ['.feedback']],
    ]);
```

```sh
php artisan atlas:generate --dry-run
php artisan atlas:generate --check
php artisan atlas:generate
php artisan atlas:generate --full --max-tokens=50000
```

| Proposed output | Contents |
| --- | --- |
| `/llms.txt` | A curated, grouped Markdown index with the project title, introduction, page links and short descriptions, following the [llms.txt proposal](https://llmstxt.org/). |
| `/sitemap.md` | A complete Markdown list of eligible pages with canonical and machine-readable URLs. Keep it separate from XML sitemaps. |
| `/llms-full.txt` | Optional combined Markdown with clear source boundaries, canonical URLs and a total size limit. Require explicit full-output approval per source. |

- Have a single catalogue resolve static routes and a provider interface for explicit dynamic parameter sets, locales and published records. Do not guess IDs or enumerate models. Require eligible GET routes, valid host configuration, enabled environments and Markdown support. Explicitly skip private, signed, unpublished, redirected, failed and personalised responses. Use an anonymous request with no inherited cookies or credentials. Require public responses for publication and explain in the dry run how to resolve Laravel’s default private cache policy for genuinely public pages. Keep build output on an explicitly configured destination.
- Link to a real Markdown representation using the route's configured query key. For header-only routes require an explicit alternative URL or a generated static Markdown file. Do not invent `.md` routes. Offer optional `Link` headers for alternates and the index, preserving existing links.
- Deduplicate by canonical URL and locale, sort deterministically, escape titles and links, and report each omission with a reason. Bound page count, bytes and estimated tokens. Never silently truncate a page. Fail a strict build if required pages fail or exceed limits. Stage a complete generation and retain the last good version on failure. Do not overwrite unrelated files.
- Have `--check` compare a candidate build to the last published manifest without writing. Report added, changed and withdrawn pages with a nonzero exit on drift.
- Support deployment and scheduled generation using the same command. Regenerate after publication changes and remove withdrawn pages from the next generation. Document how to remove previously published static files immediately when disabling discovery. Keep an optional Columbus adapter behind the catalogue interface.

**Acceptance** — A sample app has static, parameterised, private, draft, signed, translated, JSON-only and query-disabled routes. Only approved public pages appear. Every index link resolves to Markdown anonymously. Two unchanged builds are byte-identical. A failed build leaves the previous generation intact.

## 5. Upgrade and release

- **Compatibility tests.** Turn the reproduced failures into executable tests. Run the old contract fixtures alongside the new document presenter and a sample third-party renderer. Test PHP 8.3–8.5 against the proposed Laravel matrix, including stable Testbench 11, lowest compatible dependencies and clean consumer installations. Include pushes to `v2` in CI.
- **Migration rehearsal.** Install v1.0.0 in a sample app with published config, dynamic routes, an authorised route, a custom presenter and a warm cache. Capture representative HTML, Markdown and JSON responses. Upgrade in place, compare outputs and document intentional differences. Check cached routes and config. Discovery stays off throughout this test.
- **Publishing rehearsal.** Enable only the fixture's public catalogue. Preview, build and validate every link and size limit. Withdraw one page, rebuild, and verify it disappears from all public artefacts. Simulate a failed write and concurrent builds. Confirm no partial generation becomes visible. Disabling generation must include instructions to remove or roll back separately served files.
- **Release candidate.** Ship a sample app, before/after fixtures, supported-version table, upgrade guide and changelog. Benchmark conversion and bulk generation separately using a fixed corpus. Publish measured time, peak memory and token estimates. Keep the previous package, config and generated files available for rollback.

## Proposed v2.1 follow-up

| Feature | Boundary for 2.0 | Follow-up |
| --- | --- | --- |
| Columbus | Expose a public page catalogue interface and example provider. | Share approved URLs with Columbus using an optional adapter. Never infer full-text permission from an XML sitemap. |
| Tokenizers | Provide an estimator interface and a local approximation. | Add optional model-specific counters with known test vectors. |
| Visual preview | Make the CLI and HTTP output agree first. | Add a protected, local preview with HTML, Markdown and JSON comparison and publication warnings. |
| More formats | Prove the renderer API with a custom fixture. | Choose additional built-in formats from concrete consumer needs. |
| Large catalogues | Use a deterministic build manifest and bounded generation. | Add incremental rebuilds, queued batches and per-page retries once a full rebuild is measurable. |
