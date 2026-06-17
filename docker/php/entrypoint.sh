#!/bin/bash
set -e

cd /var/www/html

if [ ! -f .env ]; then
    cp .env.example .env
fi

if [ ! -d vendor ]; then
    composer install --no-interaction --prefer-dist --optimize-autoloader
fi

if ! grep -q "APP_KEY=base64:" .env 2>/dev/null; then
    if grep -q "^APP_KEY=$" .env || ! grep -q "^APP_KEY=" .env; then
        php artisan key:generate --force
    fi
fi

echo "Waiting for PostgreSQL..."
until php -r "
try {
    new PDO(
        'pgsql:host=' . getenv('DB_HOST') . ';port=' . getenv('DB_PORT') . ';dbname=' . getenv('DB_DATABASE'),
        getenv('DB_USERNAME'),
        getenv('DB_PASSWORD')
    );
    exit(0);
} catch (Throwable \$e) {
    exit(1);
}
" 2>/dev/null; do
    sleep 2
done

if [ "$1" = "php-fpm" ]; then
    php artisan migrate --force
    php artisan db:seed --force
fi

exec "$@"
