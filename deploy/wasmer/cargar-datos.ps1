<#
  Crea las tablas y carga datos en la base MySQL de Wasmer Edge, corriendo `artisan` en esta computadora.
  Wasmer Hobby no tiene SSH ni tareas previas probadas, así que se hace desde aquí con las credenciales de la base.

  Uso:  powershell -File deploy\wasmer\cargar-datos.ps1 -App TU_USUARIO/mesaviva [-Datos demo|base|ninguno]
    demo     = DemoSeeder (cuentas de prueba, reservas, platos). Es lo que usa el profesor.
    base     = DatabaseSeeder + MesaSeeder (solo lo necesario, sin cuentas de prueba).
    ninguno  = solo migrar.
  La contraseña de la base nunca se imprime. Necesita `wasmer login` hecho y PHP en esta computadora.
#>
param(
    [Parameter(Mandatory = $true)][string]$App,
    [ValidateSet('demo', 'base', 'ninguno')][string]$Datos = 'demo'
)
$ErrorActionPreference = 'Stop'
$raiz = (git rev-parse --show-toplevel).Trim()

$bd = (wasmer app database list $App --with-password -f json | Out-String | ConvertFrom-Json)[0]
if (-not $bd) { Write-Error "No encontré una base de datos para $App. ¿Ya hiciste el primer 'wasmer deploy'?"; exit 1 }

$guardado = @{}
$nuevas = @{
    DB_CONNECTION = 'mysql'; DB_HOST = $bd.host; DB_PORT = "$($bd.port)"; DB_DATABASE = $bd.name
    DB_USERNAME = $bd.username; DB_PASSWORD = $bd.password; DB_SSL_NO_VERIFY = '1'
    APP_ENV = 'staging'; APP_KEY = 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA='
    CACHE_STORE = 'array'; SESSION_DRIVER = 'array'
}
foreach ($k in $nuevas.Keys) { $guardado[$k] = [Environment]::GetEnvironmentVariable($k); Set-Item "Env:$k" $nuevas[$k] }
Push-Location $raiz
try {
    php artisan migrate --force --no-interaction --no-ansi
    if ($Datos -eq 'demo') { php artisan db:seed --class=DemoSeeder --force --no-interaction --no-ansi }
    if ($Datos -eq 'base') {
        php artisan db:seed --class=DatabaseSeeder --force --no-interaction --no-ansi
        php artisan db:seed --class=MesaSeeder --force --no-interaction --no-ansi
    }
} finally {
    Pop-Location
    foreach ($k in $nuevas.Keys) {
        if ($null -eq $guardado[$k]) { Remove-Item "Env:$k" -ErrorAction SilentlyContinue } else { Set-Item "Env:$k" $guardado[$k] }
    }
}
