FROM php:8.3-cli

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# A imagem oficial já compila curl, mbstring e xml no binário do PHP 8.3.
# As bibliotecas abaixo permitem compilá-los quando essa imagem base não os tiver.
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libcurl4-openssl-dev \
        libicu-dev \
        libonig-dev \
        libpq-dev \
        libxml2-dev \
        libzip-dev \
        unzip \
    && docker-php-ext-install -j "$(nproc)" \
        bcmath \
        intl \
        pcntl \
        pdo_pgsql \
        zip \
    && if ! php -r "exit(extension_loaded('curl') ? 0 : 1);"; then docker-php-ext-install -j "$(nproc)" curl; fi \
    && if ! php -r "exit(extension_loaded('mbstring') ? 0 : 1);"; then docker-php-ext-install -j "$(nproc)" mbstring; fi \
    && if ! php -r "exit(extension_loaded('xml') ? 0 : 1);"; then docker-php-ext-install -j "$(nproc)" xml; fi \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www

EXPOSE 8000
