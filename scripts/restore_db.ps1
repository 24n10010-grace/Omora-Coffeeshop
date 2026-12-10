<#
.SYNOPSIS
    Restore database MySQL InvenKopi OMORA dari arsip terkompresi (.sql.gz).
.EXAMPLE
    .\scripts\restore_db.ps1 -BackupFile backups\db_invenkopi_omora_20261204_1500.sql.gz
#>
param(
    [Parameter(Mandatory = $true)]
    [string]$BackupFile,
    [string]$MySqlBin = "D:\xampp84\mysql\bin\mysql.exe",
    [string]$MySqlCnf = "$env:USERPROFILE\.my.cnf"
)

$ErrorActionPreference = "Stop"
$Root = Resolve-Path (Join-Path $PSScriptRoot "..")
$EnvFile = Join-Path $Root ".env"

if (-not (Test-Path $EnvFile)) { throw ".env tidak ditemukan di $Root" }
if (-not (Test-Path $BackupFile)) { throw "File backup tidak ditemukan: $BackupFile" }

if (-not (Test-Path $MySqlBin)) {
    $cmd = Get-Command mysql -ErrorAction SilentlyContinue
    if ($cmd) { $MySqlBin = $cmd.Source } else { throw "mysql client tidak ditemukan." }
}

$DbLine = Get-Content $EnvFile | Where-Object { $_ -match '^DB_DATABASE=' } | Select-Object -Last 1
$DbName = ($DbLine -replace '^DB_DATABASE=', '').Trim('"', "'", ' ')
if (-not ($DbName -match '^[A-Za-z0-9_]+$')) {
    throw "DB_DATABASE pada .env kosong atau tidak valid."
}

Write-Warning "Restore akan mengimpor isi backup ke database '$DbName'."
$Confirm = Read-Host "Ketik RESTORE untuk melanjutkan"
if ($Confirm -ne "RESTORE") {
    Write-Output "Dibatalkan."
    exit 1
}

$TempSql = [System.IO.Path]::GetTempFileName()
try {
    $InStream = [System.IO.File]::OpenRead((Resolve-Path $BackupFile))
    $GzStream = New-Object System.IO.Compression.GzipStream($InStream, [System.IO.Compression.CompressionMode]::Decompress)
    $OutStream = [System.IO.File]::Create($TempSql)
    $GzStream.CopyTo($OutStream)
    $OutStream.Close()
    $GzStream.Close()
    $InStream.Close()

    $Args = @()
    if (Test-Path $MySqlCnf) {
        $Args += "--defaults-extra-file=$MySqlCnf"
    }
    $Args += $DbName

    Get-Content $TempSql -Raw | & $MySqlBin @Args
    Write-Output "Restore selesai ke database: $DbName"
}
finally {
    if (Test-Path $TempSql) { Remove-Item $TempSql -Force }
}
