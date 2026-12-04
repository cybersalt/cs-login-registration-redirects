<#
    Build script for plg_system_csloginregistrationredirects

    Produces a Joomla-installable ZIP with proper directory entries using 7-Zip.
    Output is written to the project root in the format:
        plg_system_csloginregistrationredirects_v{VERSION}_{YYYYMMDD}_{HHMM}.zip

    Reads the version number from csloginregistrationredirects.xml and writes
    integrity.json (shipped-file list) before zipping.

    USAGE:
        powershell -ExecutionPolicy Bypass -File build.ps1
        powershell -ExecutionPolicy Bypass -File build.ps1 -Release    # also produce non-timestamped copy for GitHub Releases

    REQUIRES:
        7-Zip installed at C:\Program Files\7-Zip\7z.exe
#>

[CmdletBinding()]
param(
    [switch]$Release
)

$ErrorActionPreference = 'Stop'

$root      = $PSScriptRoot
$manifest  = Join-Path $root 'csloginregistrationredirects.xml'
$sevenZip  = 'C:\Program Files\7-Zip\7z.exe'

if (-not (Test-Path $sevenZip)) {
    Write-Error "7-Zip not found at $sevenZip. Install 7-Zip to continue."
    exit 1
}

if (-not (Test-Path $manifest)) {
    Write-Error "Manifest not found: $manifest"
    exit 1
}

# Read version from manifest
[xml]$xml = Get-Content $manifest -Raw -Encoding UTF8
$version  = [string]$xml.extension.version
if (-not $version) {
    Write-Error "Could not read <version> from manifest."
    exit 1
}

# Shipped-file list (Joomla-Brain INTEGRITY-CHECK.md)
$integrityTool = @(
    (Join-Path $root '.joomla-brain\tools\integrity\New-IntegrityList.ps1'),
    (Join-Path (Split-Path $root -Parent) 'Joomla-Brain\tools\integrity\New-IntegrityList.ps1')
) | Where-Object { Test-Path $_ } | Select-Object -First 1
if (-not $integrityTool) { throw 'Joomla-Brain tools/integrity not found.' }

& $integrityTool -ExtensionDir $root

$timestamp = Get-Date -Format 'yyyyMMdd_HHmm'
$zipName   = "plg_system_csloginregistrationredirects_v${version}_${timestamp}.zip"
$zipPath   = Join-Path $root $zipName

# Items to ship in the package (relative to project root)
$items = @(
    'csloginregistrationredirects.xml',
    'script.php',
    'services',
    'src',
    'language',
    'integrity.json',
    'LICENSE'
)

# Verify everything exists
foreach ($item in $items) {
    $p = Join-Path $root $item
    if (-not (Test-Path $p)) {
        Write-Error "Missing required item: $item"
        exit 1
    }
}

# Clean any prior build of the same name
if (Test-Path $zipPath) {
    Remove-Item $zipPath -Force
}

Push-Location $root
try {
    Write-Host "Building $zipName ..." -ForegroundColor Cyan
    & $sevenZip a -tzip $zipPath @items | Out-Null
    if ($LASTEXITCODE -ne 0) {
        Write-Error "7-Zip exited with code $LASTEXITCODE"
        exit 1
    }
}
finally {
    Pop-Location
}

# Verify the zip has directory entries (D.... markers)
Write-Host ""
Write-Host "Verifying ZIP structure ..." -ForegroundColor Cyan
& $sevenZip l $zipPath | Select-String -Pattern '^\d{4}-\d{2}-\d{2}.*D\.\.\.\.' | ForEach-Object { Write-Host "  $_" -ForegroundColor DarkGray }

$sha  = (Get-FileHash -Algorithm SHA256 -Path $zipPath).Hash.ToLower()
$size = (Get-Item $zipPath).Length

Write-Host ""
Write-Host "Built: $zipName" -ForegroundColor Green
Write-Host "Size:  $size bytes"
Write-Host "SHA256: $sha"

# Optional non-timestamped copy for the store / GitHub Releases
if ($Release) {
    $releaseName = "plg_system_csloginregistrationredirects_v${version}.zip"
    $releasePath = Join-Path $root $releaseName
    Copy-Item $zipPath $releasePath -Force
    Write-Host ""
    Write-Host "Release copy: $releaseName" -ForegroundColor Green
}
