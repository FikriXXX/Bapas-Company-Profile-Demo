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
# Hanya satu MPM boleh aktif (prefork, wajib untuk mod_php).
rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.*
ls /etc/apache2/mods-enabled | grep -i mpm | sed "s/^/MPM-ENABLED: /"
exec docker-php-entrypoint "$@"
