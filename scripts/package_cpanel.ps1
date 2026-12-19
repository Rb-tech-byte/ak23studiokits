# AK23 Studio Kits - cPanel Packager (PowerShell Wrapper)
$ErrorActionPreference = "Stop"
$root = Split-Path -Parent $PSScriptRoot

Write-Host "Running Python POSIX-compliant cPanel packager..." -ForegroundColor Cyan
python (Join-Path $PSScriptRoot "package_cpanel.py")



