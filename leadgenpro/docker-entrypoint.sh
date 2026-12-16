#!/bin/sh
set -e

# Point Apache at whatever port the host (e.g. Render) assigns via $PORT.
sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Load the schema on first start and replace the default admin password.
php /var/www/init/init-db.php || true

exec "$@"
