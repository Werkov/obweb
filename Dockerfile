FROM php:8.5-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-jpeg --with-freetype \
    && docker-php-ext-install mysqli gd \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html
COPY . .

# Serve the public directory
ENV APACHE_DOCUMENT_ROOT=/var/www/html/www
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' \
    /etc/apache2/sites-available/*.conf \
    /etc/apache2/apache2.conf \
    /etc/apache2/conf-available/*.conf \
    && mkdir -p temp log www/webcache www/data/webcache \
    && chown -R www-data:www-data temp log www/webcache www/data/webcache \
    && chmod -R u+rwX,g+rwX temp log www/webcache www/data/webcache

EXPOSE 80
