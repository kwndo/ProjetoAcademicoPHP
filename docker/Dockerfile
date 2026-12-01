FROM php:8.4-apache-bookworm

RUN docker-php-ext-install pdo_mysql \
    && php -r 'exit(extension_loaded("curl") && extension_loaded("mbstring") ? 0 : 1);'

COPY apache.conf /etc/apache2/conf-enabled/catalogo.conf
COPY php.ini /usr/local/etc/php/conf.d/zz-catalogo-local.ini
COPY conexao-local.php /opt/catalogo/conexao-local.php
