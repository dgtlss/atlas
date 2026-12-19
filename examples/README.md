# Atlas sample application

The sample overlays a disposable Laravel skeleton with an installation guide, translated route, legacy presenter, header-only page and examples of private, unsigned, draft and JSON-only routes. It replaces the skeleton's web routes and published Atlas config. Run it only on a fresh app.

From the package root, with PHP 8.4 or later and SQLite available, run the following commands.

```sh
project="$(mktemp -d)/consumer"
composer create-project 'laravel/laravel:^13' "$project" -n
bash examples/consumer.sh "$project"
cd "$project"
php artisan atlas:preview docs.show --param=locale=fr --param=slug=routing --stats
php artisan serve
```

Use `laravel/laravel:^12` for Laravel 12. The script installs the local checkout through Composer, exercises the default-off state and publishes a fixture catalogue. It verifies every generated link, compares body bytes from HTTP, CLI and combined output, and runs a database-backed queue worker. Set `APP_URL` to the actual origin and regenerate after changing hosts. The sample uses the default Laravel job and batch migrations.

[GuidePresenter.php](GuidePresenter.php) exercises the v1 presenter contract. [Guides.php](Guides.php) supplies dynamic parameters and locales. The protected screen requires your own login flow and `viewAtlas` gate. The sample never creates an administrative account.

## Benchmark

Run `php vendor/dgtlss/atlas/examples/benchmark.php` from the sample application with the route cache cleared. This uses the same fixed [guide](guide.html) for 100 conversions and for 100 distinct anonymous full-publication requests. It uses a temporary destination in dry-run mode. The single-page loop measures extraction and conversion. The bulk run includes route dispatch, extraction, rendering and assembly.

| Workload | Median of 3 runs | Peak memory | Approximate tokens |
| --- | ---: | ---: | ---: |
| 100 conversions | 24.4 ms | 20 MiB | 7,900 body tokens |
| 100-page dry run | 64.1 ms | 22 MiB | 17,702 output tokens |

Measured locally on PHP 8.5.14 with Laravel 12.77.0. The dry run emitted 71,004 bytes in memory. Application middleware, databases and actual page sizes will affect timing.
