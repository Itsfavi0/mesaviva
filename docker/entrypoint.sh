#!/bin/sh
# Prepara MesaViva al arrancar el contenedor `app` y luego lanza lo que pida el CMD (php-fpm).
set -e
cd /var/www/html

if [ -z "$APP_KEY" ]; then
    echo "Falta APP_KEY. Genera una con:  php artisan key:generate --show" >&2
    exit 1
fi

# El código ya está compilado: se guarda en caché lo que Laravel puede guardar.
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Migraciones: crean o actualizan las tablas. Son seguras de repetir.
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php artisan migrate --force
fi

# Datos iniciales (se pueden repetir sin duplicar nada):
#   base  → roles, estados, turnos, días, alérgenos, la carta de 30 platos y las 19 mesas del local (un local real);
#   demo  → lo anterior más las 6 cuentas de demostración (clave conocida: no corren si APP_ENV=production);
#   none  → no siembra nada (por defecto).
case "${SEED_DATA:-none}" in
    base)
        php artisan db:seed --class=DatabaseSeeder --force
        php artisan db:seed --class=MesaSeeder --force
        ;;
    demo)
        php artisan db:seed --class=DemoSeeder --force
        ;;
    none) ;;
    *)
        echo "SEED_DATA debe ser none, base o demo (llegó: $SEED_DATA)" >&2
        exit 1
        ;;
esac

exec "$@"
