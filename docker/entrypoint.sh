#!/bin/sh
# Prepara MesaViva al arrancar el contenedor `app` y luego lanza lo que pida el CMD (php-fpm).
set -e
cd /var/www/html

if [ -z "$APP_KEY" ]; then
    echo "Falta APP_KEY. Genera una con:  php artisan key:generate --show --no-ansi" >&2
    exit 1
fi

# Laravel exige una clave de 32 bytes en base64 («base64:...»). Si trae un carácter de más (un espacio, un salto de línea o los códigos
# de color de la terminal al generarla desde un script), da un error críptico en cada página: mejor avisar aquí.
if ! php -r '$k = getenv("APP_KEY"); exit(strncmp($k, "base64:", 7) === 0 && strlen((string) base64_decode(substr($k, 7), true)) === 32 ? 0 : 1);'; then
    echo "APP_KEY no es válida: debe ser «base64:» seguida de 32 bytes en base64, sin espacios ni caracteres extra. Genera una con:  php artisan key:generate --show --no-ansi" >&2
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
