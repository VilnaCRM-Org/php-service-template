# syntax=docker/dockerfile:1
#
# The image of the Kubernetes deploy contract (docs/deployment.md). Build it from the repository
# root:
#
#   docker build -f infrastructure/docker/Dockerfile .
#
# The LAST stage is the production image, because the org workflow `service-publish.yml` has no
# input for a build stage. `.dockerignore` in the repository root is its ignore file.
#
# Alpine deletes the old builds of a package, so an exact version would break the build within weeks.
# `~=` pins the major version instead, and the digest of the base image fixes the Alpine branch.

# Every base image is pinned by the digest of its multi-arch index (amd64 and arm64).
FROM composer/composer:2-bin@sha256:d3e0428ae2845c9a97ffc106720a3eacd8316729f976b760b29c226a84fce6af AS composer
FROM mlocati/php-extension-installer:2.13@sha256:584fcc217b94a10187367552f6571cd8680ee4bf22bd752f1087a7d55e35e7de AS php_extension_installer

# PHP with the extensions that the application needs at run time, and nothing else.
FROM dunglas/frankenphp:1.14.2-php8.3.38-alpine@sha256:1cb7a8e93cde46994db23661eb346035e6c90be45d4718c50e031299b601a1eb AS frankenphp_base

# A download that breaks inside a pipe fails the build.
SHELL ["/bin/ash", "-eo", "pipefail", "-c"]

COPY --from=php_extension_installer --link /usr/bin/install-php-extensions /usr/local/bin/

WORKDIR /tmp/phpredis

# The extensions outside the PHP source are pinned by commit, which also fixes their content.
# apcu 5.1.28, phpredis 6.4.0, php-rdkafka 6.0.5. The packages are those of $PHPIZE_DEPS.
RUN set -eux; \
    apk add --no-cache --virtual .phpize-deps \
        autoconf~=2 dpkg-dev~=1 dpkg~=1 file~=5 g++~=15 gcc~=15 make~=4 musl-dev~=1 pkgconf~=3 re2c~=4; \
    install-php-extensions \
        intl \
        opcache \
        pcntl \
        pdo_pgsql \
        krakjoe/apcu@819fce90c469a5666b1706036cd66120af419f1f \
        arnaud-lb/php-rdkafka@2df0c74170d95d027e6773d3a9afb1fab5917558; \
    # The archive of phpredis lacks the submodule that the installer insists on; it is not needed. \
    curl --fail --silent --show-error --location --proto '=https' \
        https://codeload.github.com/phpredis/phpredis/tar.gz/94d9f04ef060da8c19d62b9566ac8d62ff7f5a83 \
        | tar -xz --strip-components=1; \
    phpize; \
    ./configure; \
    make -j"$(nproc)"; \
    make install; \
    docker-php-ext-enable redis; \
    find . -mindepth 1 -delete; \
    apk del --no-cache .phpize-deps

WORKDIR /srv/app

COPY --link infrastructure/docker/php/conf.d/app.ini $PHP_INI_DIR/conf.d/

# Development and CI: composer, git, xdebug and the dev Caddyfile. Never published.
FROM frankenphp_base AS frankenphp_dev

ENV APP_ENV=dev
ENV COMPOSER_ALLOW_SUPERUSER=1
ENV PATH="${PATH}:/root/.composer/vendor/bin"
ENV XDEBUG_MODE=off

RUN apk add --no-cache \
    acl~=2 \
    bash~=5 \
    bats~=1 \
    curl~=8 \
    file~=5 \
    gettext~=1 \
    git~=2 \
    make~=4

# xdebug 3.5.3, pinned by commit.
RUN set -eux; \
    apk add --no-cache --virtual .phpize-deps \
        autoconf~=2 dpkg-dev~=1 dpkg~=1 g++~=15 gcc~=15 linux-headers~=7 musl-dev~=1 pkgconf~=3 re2c~=4; \
    install-php-extensions \
        xsl \
        zip \
        xdebug/xdebug@127bbcb980400752221cfaa54bdc1420e6ef3c12; \
    apk del --no-cache .phpize-deps

COPY --link --from=ghcr.io/symfony-cli/symfony-cli:latest@sha256:e4cf5473fb10649a3774a8c5035109e451016de4910ea0fff38bb8d525c5a322 /usr/local/bin/symfony /usr/local/bin/symfony
COPY --from=composer --link /composer /usr/bin/composer
COPY --link infrastructure/docker/php/conf.d/app.dev.ini $PHP_INI_DIR/conf.d/
COPY --link --chmod=755 infrastructure/docker/php/docker-entrypoint.sh /usr/local/bin/docker-entrypoint
COPY --link infrastructure/docker/caddy/Caddyfile /etc/caddy/Caddyfile

RUN mv "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"; \
    git config --global --add safe.directory /srv/app

COPY --link composer.* symfony.* ./
COPY --link packages packages
RUN set -eux; \
    CAPTAINHOOK_DISABLE=true composer install --prefer-dist --no-interaction --no-progress \
        --no-scripts --no-autoloader; \
    composer clear-cache

COPY --link . ./
RUN composer dump-autoload --optimize

ENTRYPOINT ["docker-entrypoint"]
HEALTHCHECK --start-period=180s CMD ["curl", "-fsS", "http://localhost:8081/ping"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]

# The application without development packages, with a compiled container.
FROM frankenphp_base AS vendor

ENV APP_ENV=prod
ENV APP_BUILD_DIR=/srv/app/var/build
# The compiled container keeps this path, so it must be the one of the cluster.
ENV APP_CACHE_DIR=/tmp/cache
ENV COMPOSER_ALLOW_SUPERUSER=1
# A path repository is copied, so that the image holds the package and no link to its source.
ENV COMPOSER_MIRROR_PATH_REPOS=1

RUN apk add --no-cache git~=2 unzip~=6
COPY --from=composer --link /composer /usr/bin/composer

COPY --link composer.* symfony.* ./
COPY --link packages packages
RUN composer install --prefer-dist --no-dev --no-autoloader --no-scripts --no-progress --no-interaction

COPY --link . ./
# The configuration comes only from the environment: the runtime does not look for a .env file.
# The console needs a value for each variable without a default. These exist for one command, connect
# to nothing and are not compiled in.
RUN set -eux; \
    composer config --json extra.runtime '{"disable_dotenv": true}'; \
    composer dump-autoload --classmap-authoritative --no-dev; \
    APP_SECRET=build DB_URL=postgresql://build@127.0.0.1/build DB_VERSION=16 \
    KAFKA_BOOTSTRAP_SERVERS=127.0.0.1:9 KAFKA_CLIENT_ID=build MESSENGER_TRANSPORT_DSN=kafka://default \
        sh -c 'php bin/console cache:warmup --no-debug && php bin/console assets:install public --no-debug'; \
    rm -rf /tmp/cache var/cache var/log packages infrastructure composer.* symfony.lock; \
    chmod -R a=rX /srv/app

# Everything that the server does not need is removed here, so that the final image never had it.
FROM frankenphp_base AS runtime

RUN set -eux; \
    # curl the program; PHP keeps its library. \
    apk del --no-cache curl; \
    rm -rf /usr/src /usr/local/include /usr/local/lib/php/build /usr/local/lib/php/doc \
        /usr/local/lib/php/test /usr/local/php /etc/frankenphp /tmp/* /var/cache/apk/*; \
    for tool in install-php-extensions pear peardev pecl phar phar.phar php-cgi php-config phpdbg phpize; do \
        rm -f "/usr/local/bin/$tool"; \
    done; \
    rm -f /usr/local/bin/docker-php-*; \
    # The binary has cap_net_bind_service as a file capability. A pod that drops ALL capabilities \
    # cannot execute such a file, and port 8080 does not need it. \
    setcap -r /usr/local/bin/frankenphp; \
    apk del --no-cache libcap libcap-getcap libcap-setcap libcap-utils; \
    mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"; \
    rm -f "$PHP_INI_DIR/php.ini-development"; \
    # Only these directories go into the final image. \
    mkdir /rootfs; \
    cp -a /bin /etc /home /lib /root /sbin /srv /tmp /usr /var /rootfs/; \
    install -d /rootfs/dev /rootfs/proc /rootfs/run /rootfs/sys; \
    # The builder mounts its own files here during a RUN; they must not go into the image. \
    rm -f /rootfs/etc/resolv.conf; \
    printf '127.0.0.1\tlocalhost\n::1\tlocalhost\n' > /rootfs/etc/hosts

FROM scratch AS frankenphp_prod

COPY --from=runtime /rootfs /
COPY --link infrastructure/docker/php/conf.d/app.prod.ini /usr/local/etc/php/conf.d/
COPY --link infrastructure/docker/caddy/Caddyfile.prod infrastructure/docker/caddy/Caddyfile.worker /etc/caddy/
COPY --from=vendor /srv/app /srv/app

# `publish.yml` passes the commit; /version.json answers with it.
ARG COMMIT_SHA=unknown
ENV COMMIT_SHA=${COMMIT_SHA}

# Only /tmp is writable in the cluster (read-only root), so everything that is written goes there.
ENV PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin \
    PHP_INI_DIR=/usr/local/etc/php \
    GODEBUG=cgocheck=0 \
    XDG_CONFIG_HOME=/tmp/caddy \
    XDG_DATA_HOME=/tmp/caddy \
    APP_ENV=prod \
    APP_DEBUG=0 \
    APP_BUILD_DIR=/srv/app/var/build \
    APP_CACHE_DIR=/tmp/cache \
    APP_LOG_DIR=/tmp/log

WORKDIR /srv/app
USER 10001:10001
EXPOSE 8080 9090
STOPSIGNAL SIGTERM
HEALTHCHECK --interval=10s --timeout=3s --start-period=30s CMD ["wget", "-q", "-O", "/dev/null", "http://127.0.0.1:8080/ping"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile.prod", "--adapter", "caddyfile"]
