#!/usr/bin/env bash
# Run from this repository against a disposable, freshly installed Laravel skeleton.
set -euo pipefail
repo="$PWD"
cd "$1"
test ! -f config/atlas.php
composer config repositories.atlas "{\"type\":\"path\",\"url\":\"$repo\",\"options\":{\"versions\":{\"dgtlss/atlas\":\"2.x-dev\"}}}"
composer require dgtlss/atlas:2.x-dev -n --no-progress
php artisan vendor:publish --tag=atlas-config
cp "$repo/examples/"{Guides,GuidePresenter}.php app/
cp "$repo/examples/guide.html" resources/
cp "$repo/examples/routes.php" routes/web.php
php artisan config:cache
php artisan route:cache
php artisan atlas:preview guide --stats > storage/preview.md
if php artisan atlas:generate; then exit 1; fi
php artisan config:clear
php artisan route:clear
cat > config/atlas.php <<'PHP'
<?php
$config = require base_path('vendor/dgtlss/atlas/config/atlas.php');
$config['discovery']['enabled'] = true;
$config['discovery']['providers'] = [App\Guides::class];
return $config;
PHP
php artisan config:cache
php artisan route:cache
php artisan atlas:doctor
php artisan atlas:generate --full --dry-run
php artisan atlas:generate --full
php artisan atlas:generate --full --check --incremental
php "$repo/examples/verify.php"
php artisan atlas:generate --full --queue
php artisan queue:work --stop-when-empty --sleep=0
php -r 'if (glob("storage/app/private/atlas/atlas-v2/build-*")) exit(1);'
php artisan atlas:generate --full --check
