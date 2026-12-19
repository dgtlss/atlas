# Contributing

Use PHP 8.4 or 8.5 with the committed Laravel 13 lockfile. Run `composer install`, `composer validate --strict`, `composer lint` and `composer test`. For development on PHP 8.3 resolve the Laravel 12 dependencies in a separate checkout.

```sh
composer update --with 'laravel/framework:^12' --with 'orchestra/testbench:^10'
ATLAS_TOKEN_TESTS=1 vendor/bin/phpunit
```

For Laravel 13 use `^13` and `^11` respectively. Add `--prefer-lowest --prefer-stable` for a lower-dependency run. Model tests need a cached tokenizer vocabulary or access to download it. Other tests are offline. Use `UPDATE_ATLAS_FIXTURES=1 vendor/bin/phpunit --filter GoldenTest` only when intentionally updating fixtures. Review the resulting Markdown and JSON diffs.

Exercise the [sample consumer](examples/README.md) with route and config caching before changing the package provider, CLI or publication format. Keep public discovery and local preview opt-in.
