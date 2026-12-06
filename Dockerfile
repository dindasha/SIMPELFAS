FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev \
    && docker-php-ext-install pdo pdo_pgsql \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public

RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf \
    && printf "ServerName localhost\n<Directory /var/www/html/public/uploads>\n    Options -Indexes\n    php_admin_flag engine off\n    RemoveHandler .php .phtml .php3 .php4 .php5 .phps\n</Directory>\n" > /etc/apache2/conf-available/simpelfas.conf \
    && a2enconf simpelfas

RUN printf "upload_max_filesize = 5M\npost_max_size = 8M\n" > /usr/local/etc/php/conf.d/uploads.ini

WORKDIR /var/www/html

COPY config/ ./config/
COPY src/ ./src/
COPY public/ ./public/

RUN mkdir -p /var/www/html/public/uploads \
    && chown -R www-data:www-data /var/www/html/public/uploads \
    && chmod -R 775 /var/www/html/public/uploads

EXPOSE 80
