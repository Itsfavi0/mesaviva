<#
  Prepara la carpeta limpia que se sube a Wasmer Edge. NO sube nada: solo arma la carpeta.

  Qué hace (el porqué está en docs/guia/11-despliegue-en-wasmer.md):
    1. Copia los archivos de Git (incluye lo que ya está en el índice o modificado, no lo ignorado: nada de .env).
    2. Copia public/build (el front-end compilado; si falta, corre `npm run build`).
    3. Quita las dependencias de desarrollo y regenera `vendor` para PHP 8.3 con Composer dentro de Docker.
    4. Genera bootstrap/cache y copia wasmer.toml y app.yaml.

  Uso (desde la carpeta del proyecto):  powershell -File deploy\wasmer\preparar.ps1 [-Salida C:\ruta\carpeta]
  Necesita: Git, PHP, Node y Docker Desktop encendido.
#>
param([string]$Salida = (Join-Path $env:TEMP 'mesaviva-wasmer'))
$ErrorActionPreference = 'Stop'
$raiz = (git rev-parse --show-toplevel).Trim()
$receta = Join-Path $raiz 'deploy\wasmer'
$marca = Join-Path $Salida '.mesaviva-wasmer'

function Falla($m) { Write-Error $m; exit 1 }

if (Test-Path $Salida) {
    # Solo borra carpetas que este mismo script creó antes.
    if (-not (Test-Path $marca)) { Falla "La carpeta $Salida ya existe y no la creó este script. Elige otra con -Salida." }
    Remove-Item -Recurse -Force $Salida
}
New-Item -ItemType Directory -Path $Salida | Out-Null
New-Item -ItemType File -Path $marca | Out-Null

Write-Host '1/5 Copiando los archivos de Git...'
$ref = (git -C $raiz stash create)
if (-not $ref) { $ref = 'HEAD' }
$tar = Join-Path $env:TEMP 'mesaviva-wasmer.tar'
git -C $raiz archive --format=tar -o $tar $ref
tar -xf $tar -C $Salida
Remove-Item $tar
foreach ($p in 'tests', 'docs', 'docker', 'deploy', 'Dockerfile', 'docker-compose.yml', 'phpunit.xml', 'postcss.config.js', 'tailwind.config.js', 'vite.config.js', 'package.json', 'package-lock.json', 'CLAUDE.md', 'DESIGN.md', 'PRODUCT.md', 'README.md', '.impeccable', '.dockerignore') {
    Remove-Item -Recurse -Force (Join-Path $Salida $p) -ErrorAction SilentlyContinue
}

Write-Host '2/5 Copiando el front-end compilado...'
if (-not (Test-Path (Join-Path $raiz 'public\build\manifest.json'))) {
    Push-Location $raiz; npm run build; Pop-Location
}
Copy-Item -Recurse (Join-Path $raiz 'public\build') (Join-Path $Salida 'public\build')

Write-Host '3/5 Regenerando vendor para PHP 8.3 con Composer en Docker (tarda unos minutos)...'
node -e "const fs=require('fs');const f=process.argv[1];const j=JSON.parse(fs.readFileSync(f,'utf8'));delete j['require-dev'];fs.writeFileSync(f,JSON.stringify(j,null,4));" (Join-Path $Salida 'composer.json')
$c = 'mesaviva-composer-wasmer'
$ErrorActionPreference = 'Continue'; docker rm -f $c 2>$null | Out-Null; $ErrorActionPreference = 'Stop'
docker run -d --name $c composer:2 sleep 1800 | Out-Null
try {
    docker exec $c mkdir -p /work
    docker cp (Join-Path $Salida 'composer.json') "${c}:/work/composer.json"
    docker cp (Join-Path $Salida 'composer.lock') "${c}:/work/composer.lock"
    # El disco compartido de Windows es muy lento para descomprimir, por eso se instala dentro del contenedor.
    docker exec -w /work $c composer config platform.php 8.3.4
    docker exec -w /work $c composer update --no-dev --optimize-autoloader --no-scripts --no-interaction --ignore-platform-req='ext-*'
    if ($LASTEXITCODE -ne 0) { Falla 'Composer no pudo resolver las dependencias para PHP 8.3.' }
    docker cp "${c}:/work/vendor" (Join-Path $Salida 'vendor')
    docker cp "${c}:/work/composer.lock" (Join-Path $Salida 'composer.lock')
} finally {
    docker rm -f $c | Out-Null
}

Write-Host '4/5 Generando la caché de paquetes...'
Push-Location $Salida
$env:APP_KEY = 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA='
php artisan package:discover --no-ansi | Out-Null
Remove-Item Env:APP_KEY
Pop-Location

Write-Host '5/5 Copiando wasmer.toml y app.yaml...'
Copy-Item (Join-Path $receta 'wasmer.toml') $Salida
Copy-Item (Join-Path $receta 'app.yaml') $Salida

if (Test-Path (Join-Path $Salida '.env')) { Falla 'Hay un .env en la carpeta de salida; no se debe subir.' }
Write-Host ''
Write-Host "Lista: $Salida"
Write-Host 'Siguiente (desde esa carpeta):  wasmer deploy --owner TU_USUARIO --app-name mesaviva --publish-package --bump --non-interactive'
