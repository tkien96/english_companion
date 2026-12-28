param(
    [Parameter(Mandatory = $true)][string]$MySqlHome,
    [string]$PhpExe = 'php',
    [int]$Port = 33387
)

$ErrorActionPreference = 'Stop'
$base = (Resolve-Path -LiteralPath $MySqlHome).Path
$server = Join-Path $base 'bin\mysqld.exe'
$client = Join-Path $base 'bin\mysql.exe'
if (!(Test-Path -LiteralPath $server) -or !(Test-Path -LiteralPath $client)) { throw 'MySQL server or client binary not found.' }

$tempRoot = (Resolve-Path -LiteralPath ([IO.Path]::GetTempPath())).Path.TrimEnd([IO.Path]::DirectorySeparatorChar)
$directory = Join-Path $tempRoot ('companion-mysql-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $directory | Out-Null
$target = (Resolve-Path -LiteralPath $directory).Path
if ((Split-Path $target -Parent) -ne $tempRoot -or $target -ne $directory) { throw 'Unexpected MySQL test directory.' }

$workspace = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '..')).Path
$dbProcess = $null
$variables = 'MYSQL_PWD', 'APP_ENV', 'DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD', 'DB_URL'
$savedEnvironment = @{}
foreach ($name in $variables) { $savedEnvironment[$name] = [Environment]::GetEnvironmentVariable($name, 'Process') }
Push-Location $workspace
try {
    $password = 'Companion#' + [Guid]::NewGuid().ToString('N')
    $dbPath = Join-Path $target 'data'
    $initFile = Join-Path $target 'init.sql'
    $logFile = Join-Path $target 'server.log'
    [IO.File]::WriteAllText($initFile, "ALTER USER 'root'@'localhost' IDENTIFIED BY '$password'; CREATE DATABASE companion_check CHARACTER SET utf8mb4;")

    & $server --no-defaults --initialize-insecure "--basedir=$base" "--datadir=$dbPath" "--log-error=$logFile"
    if ($LASTEXITCODE -ne 0) { throw 'MySQL initialization failed.' }
    $arguments = @('--no-defaults', "--basedir=`"$base`"", "--datadir=`"$dbPath`"", "--log-error=`"$logFile`"",
        "--init-file=`"$initFile`"", '--bind-address=127.0.0.1', '--mysqlx=OFF', "--port=$Port")
    $dbProcess = Start-Process -FilePath $server -ArgumentList $arguments -WindowStyle Hidden -PassThru

    $env:MYSQL_PWD = $password
    $connection = @('--no-defaults', '--protocol=TCP', '--host=127.0.0.1', "--port=$Port", '--user=root')
    $ready = $false
    for ($attempt = 0; $attempt -lt 40; $attempt++) {
        if ($dbProcess.HasExited) { break }
        $probe = Start-Process -FilePath $client -ArgumentList ($connection + '--execute="SELECT 1"') -WindowStyle Hidden -Wait -PassThru
        if ($probe.ExitCode -eq 0) { $ready = $true; break }
        Start-Sleep -Milliseconds 300
    }
    if (!$ready) { throw 'Temporary MySQL did not accept authenticated connections.' }
    Remove-Item -LiteralPath $initFile

    $env:APP_ENV = 'testing'
    $env:DB_CONNECTION = 'mysql'
    $env:DB_HOST = '127.0.0.1'
    $env:DB_PORT = $Port
    $env:DB_DATABASE = 'companion_check'
    $env:DB_USERNAME = 'root'
    $env:DB_PASSWORD = $password
    $env:DB_URL = ''
    & $PhpExe artisan migrate --seed --force
    if ($LASTEXITCODE -ne 0) { throw 'MySQL migration or seed failed.' }
    & $PhpExe artisan test
    if ($LASTEXITCODE -ne 0) { throw 'MySQL test suite failed.' }
} finally {
    if ($dbProcess -and !$dbProcess.HasExited) {
        try { & $client @connection --execute='SHUTDOWN' *> $null } finally {
            if (!$dbProcess.WaitForExit(7000)) { Stop-Process -InputObject $dbProcess }
        }
    }
    foreach ($name in $variables) { [Environment]::SetEnvironmentVariable($name, $savedEnvironment[$name], 'Process') }
    Pop-Location
    if ((Resolve-Path -LiteralPath $target).Path -eq $target) { Remove-Item -LiteralPath $target -Recurse -Force }
}
