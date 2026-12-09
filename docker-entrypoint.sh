#!/bin/sh
set -e
# Railway memberi port lewat $PORT.
sed -i "s/Listen 80/Listen ${PORT:-80}/; s/<VirtualHost \*:80>/<VirtualHost *:${PORT:-80}>/" /etc/apache2/ports.conf /etc/apache2/sites-available/000-default.conf
# Data yang harus bertahan antar deploy dipindah ke /data (pasang Railway Volume di sini).
for d in uploads storage logs; do
  mkdir -p "/data/$d"
  if [ ! -L "/var/www/html/$d" ]; then
    cp -n "/var/www/html/$d/." "/data/$d/" 2>/dev/null || cp -rn "/var/www/html/$d/." "/data/$d/" 2>/dev/null || true
    rm -rf "/var/www/html/$d"
    ln -s "/data/$d" "/var/www/html/$d"
  fi
done
chown -R www-data:www-data /data
exec docker-php-entrypoint "$@"
