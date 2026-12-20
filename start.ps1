param([int]$Port = 8150, [string]$Php = 'D:\php\8.4\php.exe')
$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $PSScriptRoot
if (-not (Test-Path -LiteralPath $Php)) { throw 'PHP 8.4+ is required. Pass its path with -Php.' }
& $Php artisan serve --host=127.0.0.1 --port=$Port
