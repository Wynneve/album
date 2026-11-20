#!/bin/sh
set -e

if [ -f /var/www/composer.json ] && [ ! -f /var/www/vendor/autoload.php ]; then
    echo "vendor/ missing in mounted workspace; running composer install..."
    su -s /bin/sh www-data -c "COMPOSER_HOME=/tmp/composer composer install --no-interaction --prefer-dist"
fi

exec docker-php-entrypoint "$@"