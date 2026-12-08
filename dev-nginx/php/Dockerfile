FROM php:8.2-fpm-alpine
RUN docker-php-ext-install pdo_mysql
# Disalin dari backend/php.ini.example oleh prepare.mjs
COPY 99-bapas.ini /usr/local/etc/php/conf.d/99-bapas.ini
