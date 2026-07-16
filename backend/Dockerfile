FROM php:8.2-apache

RUN apt-get update && apt-get install -y \
    git \
    unzip \
    libzip-dev \
    libonig-dev \
    libcurl4-openssl-dev \
    curl \
    gnupg \
    cron && rm -rf /var/lib/apt/lists/*

RUN curl -fsSL https://download.docker.com/linux/static/stable/x86_64/docker-27.5.1.tgz -o docker.tgz \
    && tar -xzf docker.tgz \
    && mv docker/docker /usr/local/bin/ \
    && rm -rf docker docker.tgz

RUN docker-php-ext-install \
    pdo \
    pdo_mysql \
    zip \
    mbstring \
    curl

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

RUN a2enmod rewrite

ENV APACHE_DOCUMENT_ROOT /var/www/html/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf
RUN sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

WORKDIR /var/www/html

COPY composer.json ./
RUN if [ -f composer.json ]; then composer install --no-interaction --no-progress --no-scripts; fi

COPY scripts/cronjob /etc/cron.d/monitoring
RUN chmod 0644 /etc/cron.d/monitoring
RUN touch /var/log/monitoring.log && chmod 666 /var/log/monitoring.log

COPY . .

RUN if [ -f composer.json ]; then composer install --no-interaction --no-progress; fi

EXPOSE 80

CMD ["apache2-foreground"]