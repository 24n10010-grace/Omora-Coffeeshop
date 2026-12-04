<#
.SYNOPSIS
    Backup database MySQL InvenKopi OMORA ke arsip terkompresi (.sql.gz).
.EXAMPLE
    .\scripts\backup_db.ps1
#>
param(
    [string]$MySqlDumpBin = "D:\xampp84\mysql\bin\mysqldump.exe",
    [string]$MySqlCnf = "$env:USERPROFILE\.my.cnf",
    [string]$BackupDir = ""
)

$ErrorActionPreference = "Stop"
$Root = Resolve-Path (Join-Path $PSScriptRoot "..")
$EnvFile = Join-Path $Root ".env"

if (-not (Test-Path $EnvFile)) {
    throw ".env tidak ditemukan di $Root"
}

if (-not (Test-Path $MySqlDumpBin)) {
    $cmd = Get-Command mysqldump -ErrorAction SilentlyContinue
    if ($cmd) { $MySqlDumpBin = $cmd.Source } else { throw "mysqldump tidak ditemukan." }
}

$DbLine = Get-Content $EnvFile | Where-Object { $_ -match '^DB_DATABASE=' } | Select-Object -Last 1
$DbName = ($DbLine -replace '^DB_DATABASE=', '').Trim('"', "'", ' ')
if (-not ($DbName -match '^[A-Za-z0-9_]+$')) {
    throw "DB_DATABASE pada .env kosong atau tidak valid."
}

if ([string]::IsNullOrWhiteSpace($BackupDir)) {
    $BackupDir = Join-Path $Root "backups"
}
if (-not (Test-Path $BackupDir)) {
    New-Item -ItemType Directory -Path $BackupDir | Out-Null
}

$Stamp = Get-Date -Format "yyyyMMdd_HHmm"
$OutSql = Join-Path $BackupDir "${DbName}_${Stamp}.sql"
$OutGz = "${OutSql}.gz"

$Args = @()
if (Test-Path $MySqlCnf) {
    $Args += "--defaults-extra-file=$MySqlCnf"
}
$Args += @("--single-transaction", "--routines", "--triggers", $DbName)

& $MySqlDumpBin @Args | Out-File -FilePath $OutSql -Encoding utf8

$InStream = [System.IO.File]::OpenRead($OutSql)
$OutStream = [System.IO.File]::Create($OutGz)
$GzStream = New-Object System.IO.Compression.GzipStream($OutStream, [System.IO.Compression.CompressionLevel]::Optimal)
$InStream.CopyTo($GzStream)
$GzStream.Close()
$OutStream.Close()
$InStream.Close()
Remove-Item $OutSql -Force

Write-Output "Backup berhasil: $OutGz"
Write-Output "Salin file ini ke drive bersama di luar server/repo. Jangan commit dump database."
