# PHP 8.5 linked against SQLite 3.37.2 (Ubuntu 22.04's system library), the
# oldest SQLite release the package supports, with the extensions Filament
# and the content pipeline need (intl, zip, dom).
#
#   docker build -t tipi-filament-translations-sqlite337 tests/Support/sqlite337
#   docker run --rm -v "$PWD":/app tipi-filament-translations-sqlite337 php vendor/bin/pest --exclude-testsuite=Browser
FROM ubuntu:22.04

ENV DEBIAN_FRONTEND=noninteractive
RUN apt-get update \
    && apt-get install -y --no-install-recommends software-properties-common gpg-agent ca-certificates \
    && add-apt-repository -y ppa:ondrej/php \
    && apt-get update \
    && apt-get install -y --no-install-recommends php8.5-cli php8.5-sqlite3 php8.5-mbstring php8.5-xml php8.5-curl php8.5-intl php8.5-zip \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app
