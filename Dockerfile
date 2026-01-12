FROM php:8.3-apache

RUN apt-get update \
  && apt-get install -y --no-install-recommends ca-certificates \
  && rm -rf /var/lib/apt/lists/*

RUN a2enmod rewrite headers

WORKDIR /var/www/html
COPY . /var/www/html

RUN mkdir -p /var/www/html/storage \
  && chown -R www-data:www-data /var/www/html/storage
