FROM php:5.6-apache

RUN a2enmod rewrite \
    && docker-php-ext-install mysqli

WORKDIR /var/www/html
COPY . .

# Serve the public directory
ENV APACHE_DOCUMENT_ROOT=/var/www/html/www
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' \
    /etc/apache2/sites-available/*.conf \
    /etc/apache2/apache2.conf \
    /etc/apache2/conf-available/*.conf \
    && mkdir -p temp log \
    && chown -R www-data:www-data temp log \
    && chmod -R u+rwX,g+rwX temp log

EXPOSE 80
