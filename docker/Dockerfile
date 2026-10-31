# NetTrack web server: PHP 8.2 + Apache, with the MySQL driver and ping.
# Used by docker-compose.yml; the project folder is mounted in, so code changes show up right away.
FROM php:8.2-apache

# ping is needed for automatic status checks
RUN apt-get update \
    && apt-get install -y --no-install-recommends iputils-ping \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install pdo_mysql

# Serve the project folder (/var/www/html) and let its .htaccess files keep
# backend/src, backend/config, databased, ... private
COPY apache.conf /etc/apache2/sites-available/000-default.conf

# Lets .htaccess tell the browser to check for newer CSS/JS (Cache-Control)
RUN a2enmod headers

# Development settings: PHP errors go to the log (docker compose logs app)
RUN cp "$PHP_INI_DIR/php.ini-development" "$PHP_INI_DIR/php.ini"
