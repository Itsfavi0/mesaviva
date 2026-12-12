<#
  Corre las pruebas de MesaViva en PHP 8.3 (la versión que ofrece Wasmer), dentro de Docker y con un MySQL desechable.
  El proyecto se prueba normalmente en PHP 8.4; esto confirma que lo que corre en Wasmer se comporta igual.

  Qué hace (el porqué está en docs/guia/11-despliegue-en-wasmer.md):
    1. Copia los archivos de Git (incluye lo modificado y en el índice, no lo ignorado) a una carpeta temporal.
    2. Construye una imagen con PHP 8.3 y las dependencias regeneradas para 8.3. Pest 5 pide PHP 8.4, así que ahí se usa Pest 4.
    3. Levanta un MySQL 8.4 desechable, espera a que acepte conexiones por red, corre `php artisan test` y lo borra.

  Uso (desde la carpeta del proyecto):
    powershell -File deploy\wasmer\probar-en-php83.ps1                                  # toda la suite (unos 10 minutos)
    powershell -File deploy\wasmer\probar-en-php83.ps1 -Filtro tests/Feature/ErrorPagesTest.php
    -BorrarImagen                                                                        # borra la imagen (1 GB) al terminar
  Necesita: Git y Docker Desktop encendido. No toca la base local ni el .env. El código de salida es el de las pruebas.
#>
param(
    [string]$Directorio = (Join-Path $env:TEMP 'mesaviva-php83'),
    [string]$Filtro = '',
    [switch]$BorrarImagen
)
$ErrorActionPreference = 'Continue'
$raiz = (git rev-parse --show-toplevel).Trim()
$marca = Join-Path $Directorio '.mesaviva-php83'
$imagen = 'mesaviva-php83-tests'
$red = 'mesaviva83'
$bd = 'mesaviva83-db'
$clave = 'prueba83'

function Falla($m) { Write-Host $m -ForegroundColor Red; exit 1 }

if (Test-Path $Directorio) {
    # Solo borra carpetas que este mismo script creó antes.
    if (-not (Test-Path $marca)) { Falla "La carpeta $Directorio ya existe y no la creó este script. Elige otra con -Directorio." }
    Remove-Item -Recurse -Force $Directorio
}
New-Item -ItemType Directory -Path (Join-Path $Directorio 'src') -Force | Out-Null
New-Item -ItemType File -Path $marca | Out-Null

Write-Host '1/4 Copiando los archivos de Git...'
$ref = (git -C $raiz stash create)
if (-not $ref) { $ref = 'HEAD' }
$tar = Join-Path $Directorio 'src.tar'
git -C $raiz archive --format=tar -o $tar $ref
tar -xf $tar -C (Join-Path $Directorio 'src')
Remove-Item $tar
# Las vistas piden el manifiesto de Vite: si falta, se compila.
if (-not (Test-Path (Join-Path $raiz 'public\build\manifest.json'))) { Push-Location $raiz; npm run build; Pop-Location }
Copy-Item -Recurse (Join-Path $raiz 'public\build') (Join-Path $Directorio 'src\public\build')

@'
FROM php:8.3-cli
COPY --from=ghcr.io/mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN apt-get update && apt-get install -y --no-install-recommends git unzip && rm -rf /var/lib/apt/lists/*
RUN install-php-extensions pdo_mysql gd intl zip bcmath
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY src/composer.json src/composer.lock ./
RUN composer config platform.php 8.3.4 \
 && composer require --dev "pestphp/pest:^4.0" "pestphp/pest-plugin-laravel:^4.0" -W --no-interaction --no-scripts --no-progress
COPY src/ .
RUN cp .env.example .env && composer dump-autoload --no-interaction --no-scripts
'@ | Set-Content -Encoding ASCII (Join-Path $Directorio 'Dockerfile')

Write-Host '2/4 Construyendo la imagen con PHP 8.3 (la primera vez tarda unos minutos)...'
docker build -t $imagen $Directorio
if ($LASTEXITCODE -ne 0) { Falla 'No se pudo construir la imagen.' }

$codigo = 1
try {
    Write-Host '3/4 Levantando un MySQL 8.4 desechable...'
    docker rm -f $bd 2>$null | Out-Null
    docker network rm $red 2>$null | Out-Null
    docker network create $red | Out-Null
    docker run -d --name $bd --network $red -e MYSQL_ROOT_PASSWORD=$clave -e MYSQL_DATABASE=mesaviva_testing mysql:8.4 | Out-Null
    # Al arrancar por primera vez MySQL levanta un servidor temporal que solo escucha por socket y luego se reinicia:
    # hay que esperar a que acepte conexiones por RED (-h 127.0.0.1), si no las primeras pruebas fallan con «Connection refused».
    $listo = $false
    for ($i = 1; $i -le 60; $i++) {
        docker exec $bd mysqladmin ping -h 127.0.0.1 -P 3306 -uroot "-p$clave" --silent 2>$null | Out-Null
        if ($LASTEXITCODE -eq 0) { $listo = $true; break }
        Start-Sleep -Seconds 3
    }
    if (-not $listo) { Falla 'MySQL no aceptó conexiones a tiempo.' }
    Start-Sleep -Seconds 2

    Write-Host '4/4 Corriendo las pruebas en PHP 8.3...'
    $llave = 'base64:' + [Convert]::ToBase64String([byte[]](1..32 | ForEach-Object { Get-Random -Maximum 256 }))
    $orden = @('php', 'artisan', 'test')
    if ($Filtro) { $orden += $Filtro }
    docker run --rm --network $red -e DB_HOST=$bd -e DB_PORT=3306 -e DB_USERNAME=root -e "DB_PASSWORD=$clave" -e "APP_KEY=$llave" $imagen @orden
    $codigo = $LASTEXITCODE
} finally {
    docker rm -f $bd 2>$null | Out-Null
    docker network rm $red 2>$null | Out-Null
    if ($BorrarImagen) { docker rmi $imagen 2>$null | Out-Null }
}
exit $codigo
