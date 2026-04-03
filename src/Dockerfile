FROM php:8.1-apache

COPY /apache/default.conf /etc/apache2/sites-enabled/000-default.conf

RUN apt-get update && apt-get install -y \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    zlib1g-dev \
    libzip-dev \
    nano \
    gcc \
    git \
    make \
    zip \
    unzip

# Fix Apache ServerName warning
RUN echo "ServerName localhost" >> /etc/apache2/apache2.conf

# Add and Enable PHP Extensions
RUN docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd sockets
RUN docker-php-ext-install mysqli pdo pdo_mysql
RUN docker-php-ext-install zip
RUN docker-php-ext-install bcmath
RUN docker-php-ext-enable pdo_mysql

# Install MongoDB extension via PECL
RUN pecl install mongodb && docker-php-ext-enable mongodb

WORKDIR /var/www/html

RUN chown -R www-data:www-data /var/www
RUN chmod 755 /var/www

RUN sed -i '/<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf

RUN a2enmod rewrite

RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

COPY /src ./

RUN composer update --no-dev --no-interaction

RUN service apache2 restart