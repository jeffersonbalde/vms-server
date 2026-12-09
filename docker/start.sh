#!/bin/sh
# Starts the website. The settings come from the app's environment variables,
# so they are read here and not while the image is built.
set -e
cd /var/www/html

php artisan package:discover --ansi
php artisan config:cache
php artisan route:cache
php artisan view:cache

exec apache2-foreground
