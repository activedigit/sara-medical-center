<#
.SYNOPSIS
Seeds the store's local copy: languages and settings, then content, then a read-only verification.

.DESCRIPTION
Runs shop\seed\run-1-languages.php, run-2-content.php and run-3-verify.php through wp.ps1, each in its own
process (Polylang only loads its content handlers when the languages exist at start-up). Stops at the first
failure. Safe to run again: existing items are updated in place, nothing is duplicated. Seeded texts, prices and
stock return to the values in shop\seed\content, so edits made in the admin to seeded items are overwritten.

Without -SkipTheme, run 2 ends by activating the sara-shop theme, and the image sizes it registers are generated.

.PARAMETER SkipTheme
Seed everything but leave the active theme as it is.

.PARAMETER User
The administrator the runs act as. Default: sara-admin.

.EXAMPLE
.\shop\scripts\seed.ps1
.\shop\scripts\seed.ps1 -SkipTheme
#>
[CmdletBinding()]
param(
    [switch]$SkipTheme,
    [string]$User = 'sara-admin'
)

$ErrorActionPreference = 'Stop'
. (Join-Path $PSScriptRoot '_config.ps1')

$wp = Join-Path $PSScriptRoot 'wp.ps1'
$seedDir = Join-Path $SaraRepo 'shop\seed'
$userArgument = "--user=$User"

if (-not $SkipTheme) {
    $style = Join-Path $SaraWpDir 'wp-content\themes\sara-shop\style.css'
    if (-not (Test-Path -LiteralPath $style)) {
        throw "The sara-shop theme is not ready ($style is missing). Run seed.ps1 -SkipTheme, or finish the theme and its junction first."
    }
}

function Invoke-SaraSeedStep {
    param([string]$Title, [string[]]$WpArguments)
    Write-Host ''
    Write-Host ('== ' + $Title) -ForegroundColor Cyan
    & $wp @WpArguments
    if ($LASTEXITCODE -ne 0) {
        throw ("{0} failed (exit code {1}). The steps after it did not run." -f $Title, $LASTEXITCODE)
    }
}

$started = Get-Date

Invoke-SaraSeedStep 'Run 1 of 3: languages and settings' @('eval-file', (Join-Path $seedDir 'run-1-languages.php'), $userArgument)

$run2 = @('eval-file', (Join-Path $seedDir 'run-2-content.php'))
if ($SkipTheme) { $run2 += 'skip-theme' }
$run2 += $userArgument
Invoke-SaraSeedStep 'Run 2 of 3: content' $run2

if (-not $SkipTheme) {
    Invoke-SaraSeedStep 'Image sizes for the theme' @('media', 'regenerate', '--only-missing', '--yes', $userArgument)
}

Invoke-SaraSeedStep 'Run 3 of 3: verification' @('eval-file', (Join-Path $seedDir 'run-3-verify.php'), $userArgument)

Write-Host ''
Write-Host ("Seed finished in {0:N0} seconds. Store: {1}/ar/" -f ((Get-Date) - $started).TotalSeconds, $SaraWebUrl) -ForegroundColor Green
