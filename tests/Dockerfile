FROM docker.io/library/php:8.5-apache
RUN apt-get update && apt-get install -y --no-install-recommends libfreetype-dev libjpeg62-turbo-dev libpng-dev libzip-dev && docker-php-ext-configure gd --with-freetype --with-jpeg && docker-php-ext-install -j4 gd mysqli pdo_mysql zip && a2enmod rewrite headers
