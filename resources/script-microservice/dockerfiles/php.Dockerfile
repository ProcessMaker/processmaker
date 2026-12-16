FROM php:8.x-cli-alpine

# Copy over our PHP libraries/runtime
COPY ./src-custom /opt/executor
COPY ./src-versions/composer.json /opt/executor/composer.json

# Set working directory to our /opt/executor location
WORKDIR /opt/executor

# Install composer
RUN curl -sS https://getcomposer.org/installer -o composer-setup.php
RUN php composer-setup.php --install-dir=/usr/local/bin --filename=composer

RUN apk update && apk add --no-cache git zip unzip

# Download and set the bundle
RUN curl -kLo /usr/local/share/cacert.pem https://curl.se/ca/cacert.pem
ENV CURL_CA_BUNDLE=/usr/local/share/cacert.pem
ENV SSL_CERT_FILE=/usr/local/share/cacert.pem

# Apply to PHP
RUN echo "openssl.cafile=/usr/local/share/cacert.pem" >> /usr/local/etc/php/php.ini \
    && echo "curl.cainfo=/usr/local/share/cacert.pem" >> /usr/local/etc/php/php.ini

RUN composer install

COPY processmaker/sdk-php /opt/sdk-php
RUN composer config repositories.sdk-php path /opt/sdk-php
RUN composer require processmaker/sdk-php:@dev

CMD [ "sleep", "infinity" ]
