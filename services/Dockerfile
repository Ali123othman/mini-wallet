# One recipe, three images: the SERVICE build argument picks the code to copy.
FROM php:8.2-apache
ARG SERVICE
RUN docker-php-ext-install mysqli \
 && echo "FallbackResource /index.php" > /etc/apache2/conf-available/router.conf \
 && a2enconf router
COPY common/lib.php /var/www/lib.php
COPY ${SERVICE}/index.php /var/www/html/index.php
