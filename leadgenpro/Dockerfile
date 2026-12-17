FROM php:8.2-apache

# PDO MySQL driver required by api/config.php
RUN docker-php-ext-install pdo pdo_mysql

# Allow .htaccess to take effect: it rewrites URLs and sets security and cache headers
RUN a2enmod rewrite headers expires \
    && sed -ri -e 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf

WORKDIR /var/www/html
COPY . .

# Installer/build artifacts that shouldn't ship in the web root. The schema and
# the first-start script move out of it so nobody can download them.
RUN rm -f install.php README-INSTALL.txt \
    && mkdir -p /var/www/init \
    && mv database.sql docker/init-db.php /var/www/init/ \
    && rm -rf docker Dockerfile docker-entrypoint.sh render.yaml

# Render (and most PaaS hosts) tell the container which port to listen on via
# $PORT; Apache's own config files don't support shell-style ${VAR:-default}
# expansion, so resolve it at container start instead.
ENV PORT=80
COPY docker-entrypoint.sh /usr/local/bin/
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

EXPOSE 80
ENTRYPOINT ["docker-entrypoint.sh"]
CMD ["apache2-foreground"]
