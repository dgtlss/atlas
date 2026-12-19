# Publishing with Atlas

## Approve pages

Set `APP_URL` to your site's HTTP or HTTPS origin, including any port. In `config/atlas.php` enable `discovery.enabled` and set `discovery.title`, `discovery.intro` and `discovery.path`. The default destination is `storage/app/private/atlas`. Reserve it for Atlas and keep it outside every web root. Rebuild Laravel configuration and route caches after changing registration.

Add approval to each eligible named route. Only genuinely public, stateless pages should return an explicit public cache policy. Ordinary Laravel responses default to private. Keep all access controls in place. A dedicated stateless public route group avoids cookies from session middleware.

```php
Route::get('/docs/install', fn () => response()->view('install')->setPublic())
    ->name('docs.install')
    ->atlas([
        'discovery' => [
            'title' => 'Installation',
            'description' => 'Install the package.',
            'group' => 'Getting started',
            'curated' => true,
            'full' => false,
            'required' => true,
        ],
    ]);
```

`curated => false` keeps the link out of the short index. `published => false` omits a draft. `required => true` makes an omission fail the build. Full text requires both `full => true` and the `--full` flag. A header-only route requires those permissions to create an addressable static Markdown copy. Atlas skips it otherwise. Set `headers.links` to enable alternate and index links on approved public HTML.

For dynamic routes, implement `Dgtlss\Atlas\Contracts\PageProvider` and register the class in `discovery.providers`. See [Guides.php](../examples/Guides.php). Yield explicit route names, scalar parameter maps, locale and publication details. Use stable ordering. A provider can narrow the route's full permission. It cannot approve an unlisted route or widen full access. For a static route supplied by a provider, set `provider_only => true` on the route to skip automatic inclusion. Use distinct locale URLs that resolve in a fresh browser.

## Review and publish

```sh
php artisan atlas:doctor
php artisan atlas:generate --full --dry-run
php artisan atlas:generate --full --max-tokens=50000
php artisan atlas:generate --full --check
```

The dry run lists approved links and omissions without publishing. The check compares a candidate with the current snapshot, reports additions, changes and withdrawals, and exits nonzero on drift. Use consistent flags between builds and checks. A build without `--full` withdraws the full file and any header-only copies.

Approved routes must serve anonymous Markdown with HTTP 200. Private, signed, credential-dependent, cookie-setting, no-store, redirected, empty or failed pages are excluded. Fix the first warning before making a page public. By default optional omissions are reported and removed in the next snapshot. Use `--strict` to fail on any ineligible source. Identical duplicates are merged by canonical URL and locale. Conflicting duplicates fail.

| Public address | Contents |
| --- | --- |
| `/llms.txt` | Project title, introduction and grouped links with descriptions |
| `/sitemap.md` | All eligible machine and canonical URLs, labelled by locale |
| `/llms-full.txt` | Opted-in full content with source boundaries, when present |
| `/atlas/pages/{hash}.md` | A current full-approved header-only page |

The default bounds are 500 sources, 5,000,000 bytes and 1,000,000 estimated tokens. The byte limit applies separately to the source collection and final outputs. Token accounting includes all emitted files, including boundaries and repeated static copies. `--max-bytes` and `--max-tokens` can lower the configured ceilings. `--model` uses the same local counter as preview. Pages are never truncated.

## Scheduled and queued builds

```php
Schedule::command('atlas:generate --full --incremental')->hourly()->withoutOverlapping();
```

Incremental builds still run each controller, check publication policy and fingerprint the source. Unchanged built-in conversions or presenters with a matching `CacheRevision` can reuse the previous Markdown. Run a full rebuild after code changes or bump `cache.version`. Atlas keeps private source representations for the next run, including link-only pages. Only the allowlisted output files are served.

```sh
php artisan atlas:generate --full --incremental --queue
php artisan queue:work
```

Use Laravel's configured queue and batch repository with a shared private filesystem supporting locks and atomic renames. The standard database-backed queue needs its jobs and job_batches tables. No database is required for synchronous generation. Workers and web processes must use the same configuration, application code, destination and hostname.

The command returns a batch ID. One job stages each page with up to three attempts for required failures or transient HTTP 429 and 5xx responses. The final job checks the catalogue, configuration, limits and current generation before publishing. Monitor failed jobs and logs, then run `--check` after completion. A successful dispatch alone does not confirm publication. Rebuild when records change while workers are running. Restart workers after deployment.

## Storage, withdrawals and rollback

Atlas stores a checksummed JSON snapshot under `<path>/atlas-v2` and atomically switches a locked `current` pointer. It never writes to `public/`. A failed write leaves the previous snapshot live. Concurrent builds based on an older snapshot must be rerun. Keep enough memory for decoded snapshots and staged content. Older snapshots and failed `build-*` directories stay private for recovery. Prune them according to your retention policy after confirming no workers need them.

Remove a record or its approval, regenerate and verify every public output. For immediate removal, disable discovery, rebuild configuration and route caches, restart workers and purge any CDN or separately exported files. Disabling discovery leaves normal Atlas representations active. Remove route opt-in or change application access controls if the underlying page must be withdrawn too.

To restore a known-good generation under maintenance, stop builds, verify its approved content and restore the corresponding 64-character snapshot ID in `current` using a same-directory atomic rename. Check the served links before resuming traffic. Avoid restoring withdrawn content.

## Optional Columbus integration

The adapter selects live approved pages whose routes carry `Mappable`, `mappable` or the explicit `discovery.columbus => true` setting. `app(ColumbusAdapter::class)->urls()` yields their canonical URLs. An XML sitemap never grants publication approval.

For a dedicated Columbus sitemap, call the adapter in a console command. It temporarily supplies concrete GET routes to Columbus and restores the router after the command. This operation uses Columbus's own `public/sitemap.xml` writer and replaces that XML file. Use it only when Atlas should supply the entire XML sitemap.

```php
use Dgtlss\Atlas\Discovery\ColumbusAdapter;
use Illuminate\Support\Facades\Artisan;

app(ColumbusAdapter::class)->withApprovedRoutes(
    fn () => Artisan::call('columbus:map')
);
```

Atlas does not require Columbus. Configure Columbus separately, including its allowed GET method. The example targets the 1.2.2 command's `Mappable` convention.
