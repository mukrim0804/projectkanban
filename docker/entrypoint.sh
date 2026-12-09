#!/bin/sh
set -eu

# Ensure writable Laravel runtime directories exist
mkdir -p \
    /var/www/html/storage/framework/cache/data \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs \
    /var/www/html/bootstrap/cache

# Keep shared Nginx public volume synced with latest compiled Vite build
if [ -d /opt/public-dist ] && [ -w /var/www/html/public ]; then
    rm -rf /var/www/html/public/build
    cp -a /opt/public-dist/. /var/www/html/public/
fi

# Run migrations safely once the configured database is reachable
if [ "${SKIP_MIGRATIONS:-false}" != "true" ]; then
    echo "[entrypoint] Waiting for database (${DB_CONNECTION:-pgsql})..."
    ATTEMPTS=0
    MAX_ATTEMPTS=30
    until php -r '
        $driver = getenv("DB_CONNECTION") ?: "pgsql";
        if ($driver === "sqlite") { exit(0); }
        $host = getenv("DB_HOST") ?: "postgres";
        $port = getenv("DB_PORT") ?: ($driver === "pgsql" ? "5432" : "3306");
        $db   = getenv("DB_DATABASE") ?: "kanban";
        $user = getenv("DB_USERNAME") ?: "kanban";
        $pass = getenv("DB_PASSWORD") ?: "";
        $dsn  = $driver === "pgsql"
            ? "pgsql:host={$host};port={$port};dbname={$db}"
            : "mysql:host={$host};port={$port};dbname={$db}";
        try {
            new PDO($dsn, $user, $pass, [PDO::ATTR_TIMEOUT => 2]);
            exit(0);
        } catch (Throwable $e) {
            exit(1);
        }
    ' >/dev/null 2>&1; do
        ATTEMPTS=$((ATTEMPTS + 1))
        if [ "$ATTEMPTS" -ge "$MAX_ATTEMPTS" ]; then
            echo "[entrypoint] Database not reachable after ${MAX_ATTEMPTS}s — skipping automatic migration."
            break
        fi
        sleep 1
    done

    if [ "$ATTEMPTS" -lt "$MAX_ATTEMPTS" ]; then
        echo "[entrypoint] Database ready. Running migrations & metadata seed..."
        php artisan migrate --force --no-interaction
        php artisan db:seed --force --no-interaction
    fi
fi

exec "$@"
