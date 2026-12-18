$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'

if ($env:OS -ne 'Windows_NT' -or -not [Environment]::Is64BitOperatingSystem) {
    throw 'La preparation de ce ZIP requiert Windows 64 bits.'
}

$project = Split-Path -Parent $PSScriptRoot
$distribution = Join-Path $project 'dist'
$output = Join-Path $distribution 'XPLab-Demo-Windows-x64.zip'
$temporaryRoot = (Resolve-Path -LiteralPath ([IO.Path]::GetTempPath())).Path
$stagingName = 'xplab-build-' + [guid]::NewGuid().ToString('N')
$staging = Join-Path $temporaryRoot $stagingName
$package = Join-Path $staging 'XPLab'
$portable = Join-Path $package 'outils'
$oldPath = $env:Path

# Copy the runtime only. Local configuration and test data from existing sessions stay outside the ZIP.
$runtimePaths = @(
    'app',
    'bdd',
    'public',
    'config/config.exemple.php',
    'scripts/lancer_demo.py',
    'scripts/migrer.php',
    'scripts/nettoyer_journaux.php',
    'Lancer XPLab.cmd'
)

$archives = @(
    @{
        Name = 'python.zip'
        Uri = 'https://www.python.org/ftp/python/3.13.11/python-3.13.11-embed-amd64.zip'
        Sha256 = '1EC066FB61BA5E8C73E29E048CD07C26850F74585E3A116005135B31B8004890'
        Destination = Join-Path $portable 'python'
    },
    @{
        Name = 'php.zip'
        Uri = 'https://downloads.php.net/~windows/releases/archives/php-8.5.12-1-nts-Win32-vs17-x64.zip'
        Sha256 = '2A36A2EDCB7A5B9252F638FD5E4CF84D7F6E066092654220DC0B63E5CF4E9723'
        Destination = Join-Path $portable 'php'
    },
    @{
        Name = 'mariadb.zip'
        Uri = 'https://archive.mariadb.org/mariadb-10.4.32/winx64-packages/mariadb-10.4.32-winx64.zip'
        Sha256 = 'C7239062B1E491C8292ED53F38DA633F0642C9E5B78A08673FDB4919EE7194BC'
        Destination = $portable
    }
)

New-Item -ItemType Directory -Path $staging | Out-Null
try {
    New-Item -ItemType Directory -Path $portable | Out-Null
    foreach ($path in $runtimePaths) {
        $destination = Join-Path $package $path
        New-Item -ItemType Directory -Path (Split-Path -Parent $destination) -Force | Out-Null
        Copy-Item -LiteralPath (Join-Path $project $path) -Destination $destination -Recurse
    }

    foreach ($archive in $archives) {
        Write-Host "Telechargement de $($archive.Name)..."
        $download = Join-Path $staging $archive.Name
        Invoke-WebRequest -UseBasicParsing -Uri $archive.Uri -OutFile $download
        if ((Get-FileHash -LiteralPath $download -Algorithm SHA256).Hash -ne $archive.Sha256) {
            throw "L'empreinte de $($archive.Name) ne correspond pas a l'archive attendue."
        }
        Expand-Archive -LiteralPath $download -DestinationPath $archive.Destination
    }

    @'
XPLab - Démonstration Windows 64 bits

1. Extrayez toute l'archive dans un dossier où vous pouvez écrire.
2. Double-cliquez sur Lancer XPLab.cmd.
3. Le navigateur ouvre XPLab. Choisissez un profil de démonstration.
4. Laissez le terminal ouvert. Ctrl+C arrête la démonstration.

La démonstration utilise des données fictives et une base temporaire.
Elle est accessible depuis ce poste uniquement.

Composants fournis et licences
Python 3.13.11 : outils/python/LICENSE.txt
PHP 8.5.12-1 : outils/php/license.txt
MariaDB 10.4.32 : outils/mariadb-10.4.32-winx64/COPYING
Sources MariaDB : https://archive.mariadb.org/mariadb-10.4.32/source/
'@ | Set-Content -LiteralPath (Join-Path $package 'DEMARRAGE.txt') -Encoding UTF8

    Write-Host 'Verification du demarrage avec les outils portables...'
    $env:Path = "$(Join-Path $portable 'python');$oldPath"
    & (Join-Path $portable 'python/python.exe') (Join-Path $package 'scripts/lancer_demo.py') `
        --mariadb (Join-Path $portable 'mariadb-10.4.32-winx64/bin') --port 0 --smoke-test
    if ($LASTEXITCODE -ne 0) { throw 'Le demarrage de la demonstration a echoue.' }

    New-Item -ItemType Directory -Path $distribution -Force | Out-Null
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $preparedZip = Join-Path $staging 'XPLab-Demo-Windows-x64.zip'
    [IO.Compression.ZipFile]::CreateFromDirectory($package, $preparedZip)
    Copy-Item -LiteralPath $preparedZip -Destination $output -Force
    Get-FileHash -LiteralPath $output -Algorithm SHA256
}
finally {
    $env:Path = $oldPath
    $resolvedStaging = (Resolve-Path -LiteralPath $staging).Path
    if ((Split-Path -Parent $resolvedStaging) -eq $temporaryRoot -and
        (Split-Path -Leaf $resolvedStaging) -eq $stagingName) {
        Remove-Item -LiteralPath $resolvedStaging -Recurse -Force
    }
}
