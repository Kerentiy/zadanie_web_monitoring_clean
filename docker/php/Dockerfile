FROM php:8.5-fpm

# UID/GID хостового пользователя — чтобы www-data внутри контейнера совпадал
# с владельцем bind mount на хосте (актуально для Linux, на macOS/Docker Desktop
# не критично, но не мешает)
ARG UID=1000
ARG GID=1000

# Системные библиотеки для PostgreSQL/SQLite PDO, sodium, curl, intl и zip.
# libfcgi-bin даёт cgi-fcgi для healthcheck php-fpm.
# opcache начиная с PHP 8.5 вкомпилирован в ядро и отдельной сборки не требует
# (docker-php-ext-install opcache падает с "cannot stat 'modules/*'" — модуля больше нет).
# Кэш apt чистим в этом же RUN, чтобы он не оседал отдельным слоем образа
RUN apt-get update && apt-get install -y --no-install-recommends \
        libpq-dev \
        libsqlite3-dev \
        libsodium-dev \
        libicu-dev \
        libzip-dev \
        libcurl4-openssl-dev \
        libfcgi-bin \
        cron \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pdo_sqlite sodium curl \
    && docker-php-ext-install -j"$(nproc)" intl \
    && docker-php-ext-install -j"$(nproc)" zip \
    && rm -rf /var/lib/apt/lists/*

# APCu — общая память, которую видят все воркеры php-fpm. Нужна для метрик приложения:
# PHP устроен как shared-nothing — каждый запрос начинается с чистого листа, а воркеры
# пула — отдельные процессы. Счётчик в обычной переменной умрёт в конце запроса,
# а Prometheus, придя за /metrics.php, попадёт в случайный воркер. Значит, счётчики
# надо копить вне процесса: APCu (память мастер-процесса fpm) — самый простой вариант
# для одного контейнера; при нескольких репликах php берут Redis.
# Версию фиксируем, чтобы сборка была воспроизводимой. Компилятор и phpize уже есть
# в Debian-варианте официального образа (PHPIZE_DEPS)
RUN pecl install apcu-5.1.28 \
    && docker-php-ext-enable apcu \
    && rm -rf /tmp/pear

# Composer берём готовым бинарником из официального образа —
# без curl | sh и без лишнего слоя с исходниками composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# www-data получает UID/GID хоста: файлы, которые php-fpm создаёт в volume
# (например app/vendor через composer), на хосте будут принадлежать
# текущему пользователю, а не случайному системному uid из образа.
# -o (non-unique) нужен, потому что хостовый GID часто уже занят другой системной
# группой в образе (например GID 20 — staff на macOS, а в Debian это уже dialout)
RUN groupmod -o -g "${GID}" www-data \
    && usermod -o -u "${UID}" -g "${GID}" www-data

# Код не копируем — он приезжает bind mount'ом из ./app в compose.yaml
WORKDIR /var/www/html

# Entrypoint for the dedicated scheduler container.
COPY cron-entrypoint.sh /usr/local/bin/cron-entrypoint
COPY cron.d/app-cron /etc/cron.d/app-cron
RUN chmod +x /usr/local/bin/cron-entrypoint \
    && chmod 0644 /etc/cron.d/app-cron
