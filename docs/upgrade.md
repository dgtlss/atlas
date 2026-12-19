# Upgrading from Atlas 1.0

1. Confirm PHP 8.3+ with Laravel 12 or PHP 8.4+ with Laravel 13. Keep Laravel 10 and 11 applications on Atlas 1.x.
2. Save the application lockfile, existing `config/atlas.php`, deployment and any exported content. Capture HTML, Markdown, JSON and access-denied responses from representative routes.
3. Upgrade the dependency to the v2 branch or the stable `^2.0` release when tagged. Compare the [new defaults](../config/atlas.php) with your published config. Keep your overrides. Missing named keys inherit defaults and configured lists replace earlier lists.
4. Rebuild config and route caches, restart long-lived processes, then run `php artisan atlas:doctor` and `php artisan atlas:routes`. Preview static and dynamic routes with explicit parameters. Check responses under both authorised and anonymous requests.
5. Keep discovery and preview off until reviewed. A v1 installation needs no public routes, queue workers or new database tables to continue serving Markdown and JSON.

## Behaviour changes

| Area | Review |
| --- | --- |
| Route selection | Only GET and HEAD negotiate formats. Explicit HTML preferences and zero weights are respected. Query arrays fall through. A disabled override remains part of the canonical URL. |
| Headers | Original and converted responses vary on Accept when appropriate. Atlas discards stale validators and lengths when rewriting. Recompute any application ETags after Atlas. |
| Content | One cleaned subtree supplies body, headings and summary. Check ignored sidebars, duplicate IDs and absolute URLs. Missing explicit selectors return no body content. |
| Presenters | Existing interfaces, JSON keys and frontmatter switch remain. Legacy presenters supply their own metadata and titles. Absent fields no longer cause implicit HTML extraction. Use `$context->document()` for explicit fallback. |
| Custom extensions | Move overrides of internal manager or DOM methods into a presenter, transformer or renderer. The manager delegates to `Http\Negotiator`, `Rendering\Documents`, `Rendering\Registry` and `Rendering\PayloadCache`. |
| Caching | Expect a cold `atlas:v2:` namespace. No application cache flush is needed. A TTL-only array inherits the global enablement. Set `enabled => true` explicitly and review scope and variation. |

## Rehearsal

A disposable Laravel 12.77.0 application upgraded in place from the v1.0.0 tag using published v1 config, a warm file cache, cached routes and cached configuration. The [sample HTML](../examples/guide.html) stayed byte-identical. The guide went from 451 to 419 Markdown bytes and from 1,042 to 940 JSON bytes. Navigation and ignored controls were removed and the routing link became absolute. Compare [v1 Markdown](upgrade/before.md), [v2 Markdown](upgrade/after.md), [v1 JSON](upgrade/before.json) and [v2 JSON](upgrade/after.json).

The dynamic route kept its custom query key. A legacy presenter still rendered. The protected account request returned 401 and the discovery index returned 404 before and after the upgrade. After explicit enablement, the example published four public links and omitted private and draft pages.

To roll back, disable public discovery and local preview, stop pending jobs and follow the [withdrawal steps](publishing.md). Restore the previous dependency lockfile, application code and published config together. Reinstall locked dependencies, rebuild route and config caches and restart workers. Compare the original response fixtures before reopening traffic.
