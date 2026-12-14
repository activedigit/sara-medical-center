<#
.SYNOPSIS
Builds, or completes, the store's local development copy from files already on this computer.

.DESCRIPTION
Safe to run again: each step looks at what is there and only adds what is missing. It never deletes data, never
changes an existing password and downloads nothing (except language packs, and only with -LanguagePacks).

Steps:
  1. Folders of the local copy (default: sara-shop-local next to the repository, or $env:SARA_SHOP_DEV).
  2. wp-cli.phar (from -WpCliPhar).
  3. conf\ports.ini (a new copy's ports: SARA_WEB_PORT, SARA_DB_PORT, SARA_MAIL_UI_PORT and SARA_SMTP_PORT, or
     8095, 10199, 8025 and 1025), then conf\php.ini, conf\my.ini and conf\router.php from shop\dev\conf.
  4. The MySQL data folder (root without a password, listening on 127.0.0.1 only).
  5. WordPress core (from -WordPressZip or -WordPressDir).
  6. The services (start.ps1) and the database.
  7. wp-config.php (local salts, debug log, SARA_SITE_URL) and the local-development mu-plugin.
  8. The WordPress install. The generated admin password is written only to CREDENTIALS.local.txt in the local
     copy; it is never printed.
  9. WooCommerce, Polylang and woo-poly-integration (zips from -ZipDir), activated in that order, and the
     optional language packs.
 10. Junctions to this repository's theme and plugin, then the seed (seed.ps1). A store that is already
     seeded is not seeded again; run seed.ps1 for that.

PHP, MySQL 8.0 and Mailpit come from Local's service builds (%APPDATA%\Local\lightning-services, or
$env:SARA_LIGHTNING).

.PARAMETER WordPressZip
A WordPress release zip (wordpress-x.y.z.zip from wordpress.org). Only used while WordPress is missing.

.PARAMETER WordPressDir
An unpacked WordPress folder to copy instead of a zip.

.PARAMETER ZipDir
A folder with the plugin zips as wordpress.org names them: woocommerce.x.y.z.zip, polylang.x.y.z.zip and
woo-poly-integration.x.y.z.zip. With PHP below 8.3, woo-poly-integration 1.6.x is picked (1.7 needs PHP 8.3).

.PARAMETER WpCliPhar
Path of wp-cli.phar, copied into the local copy's bin folder while it is missing there.

.PARAMETER LanguagePacks
Download the Arabic and Hebrew language packs for WordPress, WooCommerce and Polylang (needs internet). Without
them the store's WooCommerce texts (buttons, cart, checkout) stay in English; copying wp-content\languages from
another copy works too.

.PARAMETER SkipTheme
Seed without activating the sara-shop theme.

.PARAMETER SkipSeed
Stop before seeding.

.PARAMETER SiteUrl
The main site's address, written to wp-config.php as SARA_SITE_URL (no trailing slash) when that constant is
missing. Default: the Astro dev server.

.EXAMPLE
.\shop\scripts\setup.ps1 -WordPressZip C:\Downloads\wordpress-7.1.5.zip -ZipDir C:\Downloads\plugins -WpCliPhar C:\Downloads\wp-cli.phar

.EXAMPLE
A second copy next to the first one, on its own ports (recorded in its conf\ports.ini):
$env:SARA_SHOP_DEV = 'C:\work\sara-shop-test'; $env:SARA_WEB_PORT = '8096'; $env:SARA_DB_PORT = '10299'
.\shop\scripts\setup.ps1 -WordPressDir C:\work\wordpress -ZipDir C:\Downloads\plugins -WpCliPhar C:\Downloads\wp-cli.phar
#>
[CmdletBinding()]
param(
    [string]$WordPressZip,
    [string]$WordPressDir,
    [string]$ZipDir,
    [string]$WpCliPhar,
    [switch]$LanguagePacks,
    [switch]$SkipTheme,
    [switch]$SkipSeed,
    [string]$SiteUrl = 'http://127.0.0.1:4321/sara-medical-center'
)

$ErrorActionPreference = 'Stop'
. (Join-Path $PSScriptRoot '_config.ps1')

$wpScript = Join-Path $PSScriptRoot 'wp.ps1'
$templateDir = Join-Path $SaraRepo 'shop\dev\conf'
$passwordAlphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789'
$saltAlphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789!#%&()*+,-./:;<=>?@[]^_{|}~'

function Write-SaraStep {
    param([string]$Text)
    Write-Host ''
    Write-Host ('== ' + $Text) -ForegroundColor Cyan
}

function New-SaraSecret {
    param([int]$Length, [string]$Alphabet)
    $generator = [System.Security.Cryptography.RandomNumberGenerator]::Create()
    $buffer = New-Object 'System.Byte[]' 64
    $limit = 256 - (256 % $Alphabet.Length)
    $builder = New-Object System.Text.StringBuilder
    try {
        while ($builder.Length -lt $Length) {
            $generator.GetBytes($buffer)
            foreach ($byte in $buffer) {
                if ($byte -lt $limit -and $builder.Length -lt $Length) {
                    [void]$builder.Append($Alphabet[$byte % $Alphabet.Length])
                }
            }
        }
    } finally {
        $generator.Dispose()
    }
    return $builder.ToString()
}

function ConvertTo-SaraPhpString {
    param([string]$Value)
    return "'" + $Value.Replace('\', '\\').Replace("'", "\'") + "'"
}

# Template text without its "two semicolon" note lines, placeholders replaced; fails on a leftover placeholder.
function Expand-SaraTemplate {
    param([string]$TemplatePath, [hashtable]$Values)
    $kept = @()
    foreach ($line in [System.IO.File]::ReadAllLines($TemplatePath)) {
        if ($line.StartsWith(';;')) { continue }
        $kept += $line
    }
    $text = ($kept -join "`r`n") + "`r`n"
    foreach ($name in $Values.Keys) {
        $text = $text.Replace('{{' + $name + '}}', [string]$Values[$name])
    }
    if ($text.Contains('{{')) { throw "$TemplatePath has a placeholder setup.ps1 does not know." }
    return $text
}

# conf\php.ini for a PHP build: extension lines whose DLL the build lacks are commented out.
function Get-SaraPhpIniText {
    param([string]$PhpRoot, [string]$CaBundle)
    if ($CaBundle) {
        $caSlash = ConvertTo-SaraSlashPath $CaBundle
        $curlLine = 'curl.cainfo = "' + $caSlash + '"'
        $opensslLine = 'openssl.cafile = "' + $caSlash + '"'
    } else {
        $curlLine = '; curl.cainfo = (no CA bundle was found: put the path of a PEM bundle here)'
        $opensslLine = '; openssl.cafile = (no CA bundle was found: put the path of a PEM bundle here)'
    }
    $text = Expand-SaraTemplate -TemplatePath (Join-Path $templateDir 'php.ini.template') -Values @{
        PHP_DIR        = (ConvertTo-SaraSlashPath $PhpRoot)
        DEV            = (ConvertTo-SaraSlashPath $SaraDev)
        SMTP_PORT      = $SaraSmtpPort
        CURL_CAINFO    = $curlLine
        OPENSSL_CAFILE = $opensslLine
    }
    $lines = @()
    foreach ($line in ($text -split "`r`n")) {
        $m = [regex]::Match($line, '^(?:zend_)?extension=(\w+)\s*$')
        if ($m.Success -and -not (Test-Path -LiteralPath (Join-Path $PhpRoot ('ext\php_' + $m.Groups[1].Value + '.dll')))) {
            Write-Warning ("PHP extension {0} is not in this build; left out of php.ini." -f $m.Groups[1].Value)
            $line = '; ' + $line + ' (not in this PHP build)'
        }
        $lines += $line
    }
    return ($lines -join "`r`n")
}

# conf\my.ini for a MySQL 8.0 build.
function Get-SaraMyIniText {
    param([string]$MySqlRoot)
    return Expand-SaraTemplate -TemplatePath (Join-Path $templateDir 'my.ini.template') -Values @{
        MYSQL_DIR = (ConvertTo-SaraSlashPath $MySqlRoot)
        DEV       = (ConvertTo-SaraSlashPath $SaraDev)
        DB_PORT   = $SaraDbPort
    }
}

function Find-SaraCaBundle {
    $roots = @($env:ProgramFiles, ${env:ProgramFiles(x86)}, (Join-Path ([string]$env:LOCALAPPDATA) 'Programs'))
    foreach ($root in $roots) {
        if (-not $root) { continue }
        foreach ($relative in @('Git\mingw64\etc\ssl\certs\ca-bundle.crt', 'Git\mingw64\ssl\certs\ca-bundle.crt')) {
            $candidate = Join-Path $root $relative
            if (Test-Path -LiteralPath $candidate) { return $candidate }
        }
    }
    return $null
}

function Expand-SaraZip {
    param([string]$ZipPath, [string]$Destination)
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    [System.IO.Compression.ZipFile]::ExtractToDirectory((Resolve-Path -LiteralPath $ZipPath).Path, $Destination)
}

function Test-SaraEmptyFolder {
    param([string]$Folder)
    return (Test-Path -LiteralPath $Folder) -and (@(Get-ChildItem -LiteralPath $Folder -Force).Count -eq 0)
}

# Newest <slug>.<version>.zip in a folder, optionally below a version (for example below 1.7).
function Find-SaraPluginZip {
    param([string]$Folder, [string]$Slug, $Below)
    $best = $null
    $bestVersion = $null
    $pattern = '^' + [regex]::Escape($Slug) + '(?:[.-](\d+(?:\.\d+){0,3}))?\.zip$'
    foreach ($file in @(Get-ChildItem -LiteralPath $Folder -Filter '*.zip' -File)) {
        $m = [regex]::Match($file.Name, $pattern)
        if (-not $m.Success) { continue }
        $versionText = '0.0'
        if ($m.Groups[1].Success) { $versionText = $m.Groups[1].Value }
        if ($versionText -notmatch '\.') { $versionText += '.0' }
        $version = [version]$versionText
        if ($null -ne $Below -and $version -ge $Below) { continue }
        if ($null -eq $best -or $version -gt $bestVersion) {
            $best = $file.FullName
            $bestVersion = $version
        }
    }
    return $best
}

# 1. Folders ---------------------------------------------------------------------------------------------------
Write-SaraStep "Local copy: $SaraDev"
foreach ($dir in @($SaraDev, $SaraConfDir, $SaraLogDir, $SaraRunDir, $SaraMailDir, $SaraMySqlDir, $SaraBinDir, $SaraSnapshotDir)) {
    if (-not (Test-Path -LiteralPath $dir)) {
        New-Item -ItemType Directory -Path $dir | Out-Null
        Write-Host "Created $dir"
    }
}

# 2. WP-CLI ----------------------------------------------------------------------------------------------------
Write-SaraStep 'WP-CLI'
if (Test-Path -LiteralPath $SaraWpCli) {
    Write-Host "$SaraWpCli is in place."
} else {
    if (-not $WpCliPhar) { throw "wp-cli.phar is missing. Download it yourself from wp-cli.org and pass -WpCliPhar <path>." }
    if (-not (Test-Path -LiteralPath $WpCliPhar)) { throw "-WpCliPhar: $WpCliPhar was not found." }
    Copy-Item -LiteralPath $WpCliPhar -Destination $SaraWpCli
    Write-Host "Copied wp-cli.phar to $SaraBinDir"
}

# 3. Configuration files ---------------------------------------------------------------------------------------
Write-SaraStep 'Configuration'
$php = Get-SaraPhp
$mysql = Get-SaraMySql
$mailpit = Get-SaraMailpit
Write-Host ("PHP {0}, MySQL {1}, Mailpit {2}" -f $php.Name, $mysql.Name, $mailpit.Name)
$devSlash = ConvertTo-SaraSlashPath $SaraDev

if (Test-Path -LiteralPath $SaraPortsFile) {
    Write-Host "$SaraPortsFile is in place (left as is)."
} elseif (Test-Path -LiteralPath $SaraMyIni) {
    Write-Host "No $SaraPortsFile (the copy is older than it): the scripts keep the MySQL port of conf\my.ini and use the defaults or SARA_*_PORT for the others."
} else {
    $portsText = @(
        '; Ports of this local copy, written by shop/scripts/setup.ps1 when it created the copy.',
        '; The scripts read them on every run. They are also written into conf\my.ini, conf\php.ini, wp-config.php',
        '; (DB_HOST, SARA_SMTP_PORT) and WordPress''s address (siteurl, home): see shop\README.md before changing them.',
        "web=$SaraWebPort",
        "db=$SaraDbPort",
        "mail_ui=$SaraMailUiPort",
        "smtp=$SaraSmtpPort",
        ''
    ) -join "`r`n"
    Write-SaraTextFile -FilePath $SaraPortsFile -Text $portsText
    Write-Host "Wrote $SaraPortsFile"
}
Write-Host ("Ports: web {0}, MySQL {1}, Mailpit {2}, SMTP {3}." -f $SaraWebPort, $SaraDbPort, $SaraMailUiPort, $SaraSmtpPort)

if (Test-Path -LiteralPath $SaraPhpIni) {
    Write-Host "$SaraPhpIni is in place (left as is)."
} else {
    $caBundle = Find-SaraCaBundle
    if (-not $caBundle) {
        Write-Warning 'No CA bundle was found (Git for Windows ships one); HTTPS requests from PHP may fail until curl.cainfo is set in php.ini.'
    }
    Write-SaraTextFile -FilePath $SaraPhpIni -Text (Get-SaraPhpIniText -PhpRoot $php.Root -CaBundle $caBundle)
    Write-Host "Wrote $SaraPhpIni"
}

if (Test-Path -LiteralPath $SaraMyIni) {
    Write-Host "$SaraMyIni is in place (left as is)."
} else {
    Write-SaraTextFile -FilePath $SaraMyIni -Text (Get-SaraMyIniText -MySqlRoot $mysql.Root)
    Write-Host "Wrote $SaraMyIni"
}

if (Test-Path -LiteralPath $SaraRouter) {
    Write-Host "$SaraRouter is in place (left as is)."
} else {
    Copy-Item -LiteralPath (Join-Path $templateDir 'router.php') -Destination $SaraRouter
    Write-Host "Copied router.php"
}

# 4. MySQL data folder -----------------------------------------------------------------------------------------
Write-SaraStep 'MySQL data folder'
$initialized = (Test-Path -LiteralPath (Join-Path $SaraDataDir 'mysql')) -or (Test-Path -LiteralPath (Join-Path $SaraDataDir 'mysql.ibd'))
if ($initialized) {
    Write-Host "$SaraDataDir is in place."
} else {
    if ((Test-Path -LiteralPath $SaraDataDir) -and -not (Test-SaraEmptyFolder $SaraDataDir)) {
        throw "$SaraDataDir is not empty but holds no MySQL system tables. Move its contents away and run setup.ps1 again."
    }
    Write-Host 'Initializing (root without a password; MySQL listens on 127.0.0.1 only)...'
    $code = Invoke-SaraNative -FilePath $mysql.Server -ArgumentList @(('--defaults-file=' + (ConvertTo-SaraSlashPath $SaraMyIni)), '--initialize-insecure')
    if ($code -ne 0) {
        throw ("mysqld --initialize-insecure failed (exit code {0}). See {1}." -f $code, (Join-Path $SaraLogDir 'mysql-error.log'))
    }
}

# 5. WordPress core -------------------------------------------------------------------------------------------
Write-SaraStep 'WordPress files'
if (Test-Path -LiteralPath (Join-Path $SaraWpDir 'wp-load.php')) {
    Write-Host "WordPress is in place in $SaraWpDir."
} else {
    if ((Test-Path -LiteralPath $SaraWpDir) -and -not (Test-SaraEmptyFolder $SaraWpDir)) {
        throw "$SaraWpDir has files but no wp-load.php. Move them away and run setup.ps1 again."
    }
    if ($WordPressZip) {
        $unzipDir = Join-Path $SaraRunDir ('unzip-wordpress-' + [guid]::NewGuid().ToString('N').Substring(0, 8))
        Expand-SaraZip -ZipPath $WordPressZip -Destination $unzipDir
        $inner = Join-Path $unzipDir 'wordpress'
        if (-not (Test-Path -LiteralPath (Join-Path $inner 'wp-load.php'))) {
            throw "$WordPressZip does not look like a WordPress release (no wordpress\wp-load.php inside)."
        }
        if (Test-Path -LiteralPath $SaraWpDir) { Remove-Item -LiteralPath $SaraWpDir -Force }
        Move-Item -LiteralPath $inner -Destination $SaraWpDir
        Remove-Item -LiteralPath $unzipDir -Recurse -Force
        Write-Host "Unpacked $WordPressZip"
    } elseif ($WordPressDir) {
        if (-not (Test-Path -LiteralPath (Join-Path $WordPressDir 'wp-load.php'))) { throw "$WordPressDir has no wp-load.php." }
        if (Test-Path -LiteralPath $SaraWpDir) { Remove-Item -LiteralPath $SaraWpDir -Force }
        Copy-Item -LiteralPath $WordPressDir -Destination $SaraWpDir -Recurse
        Write-Host "Copied $WordPressDir"
    } else {
        throw "WordPress is missing in $SaraWpDir. Pass -WordPressZip <wordpress-x.y.z.zip> or -WordPressDir <folder>."
    }
}

# 6. Services and database -------------------------------------------------------------------------------------
Write-SaraStep 'Services'
& (Join-Path $PSScriptRoot 'start.ps1')

Write-SaraStep 'Database'
$code = Invoke-SaraNative -FilePath $mysql.Client -ArgumentList @(('--defaults-file=' + (ConvertTo-SaraSlashPath $SaraMyIni)), '--default-character-set=utf8mb4', '-e', "CREATE DATABASE IF NOT EXISTS $SaraDbName CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")
if ($code -ne 0) { throw "Could not create the database $SaraDbName (exit code $code)." }
Write-Host "Database $SaraDbName is in place."

# 7. wp-config.php and the local-development mu-plugin ---------------------------------------------------------
Write-SaraStep 'wp-config.php and mu-plugin'

$constants = @(
    @{ Name = 'WP_ENVIRONMENT_TYPE'; Value = 'local'; Raw = $false },
    @{ Name = 'WP_DEBUG'; Value = 'true'; Raw = $true },
    @{ Name = 'WP_DEBUG_LOG'; Value = "$devSlash/logs/wp-debug.log"; Raw = $false },
    @{ Name = 'WP_DEBUG_DISPLAY'; Value = 'false'; Raw = $true },
    @{ Name = 'DISABLE_WP_CRON'; Value = 'true'; Raw = $true },
    @{ Name = 'AUTOMATIC_UPDATER_DISABLED'; Value = 'true'; Raw = $true },
    @{ Name = 'WP_AUTO_UPDATE_CORE'; Value = 'false'; Raw = $true },
    @{ Name = 'FS_METHOD'; Value = 'direct'; Raw = $false },
    @{ Name = 'WP_MEMORY_LIMIT'; Value = '256M'; Raw = $false },
    @{ Name = 'SARA_SITE_URL'; Value = $SiteUrl.TrimEnd('/'); Raw = $false },
    @{ Name = 'SARA_SMTP_PORT'; Value = [string]$SaraSmtpPort; Raw = $true }
)
$wpConfig = Join-Path $SaraWpDir 'wp-config.php'
if (-not (Test-Path -LiteralPath $wpConfig)) {
    $extra = @()
    foreach ($salt in @('AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT')) {
        $extra += ("define( '{0}', {1} );" -f $salt, (ConvertTo-SaraPhpString (New-SaraSecret -Length 64 -Alphabet $saltAlphabet)))
    }
    $extra += ''
    $extra += '// Local development copy of the Sara Medical Center store (written by shop/scripts/setup.ps1).'
    foreach ($constant in $constants) {
        $literal = $constant.Value
        if (-not $constant.Raw) { $literal = ConvertTo-SaraPhpString $constant.Value }
        $extra += ("define( '{0}', {1} );" -f $constant.Name, $literal)
    }
    ($extra -join "`n") | & $wpScript config create "--dbname=$SaraDbName" '--dbuser=root' "--dbhost=${SaraHost}:$SaraDbPort" '--dbprefix=wp_' '--dbcharset=utf8mb4' '--skip-check' '--skip-salts' '--extra-php'
    if ($LASTEXITCODE -ne 0) { throw "wp config create failed (exit code $LASTEXITCODE)." }
} else {
    $configText = [System.IO.File]::ReadAllText($wpConfig)
    $added = 0
    foreach ($constant in $constants) {
        if ($configText -match ("define\s*\(\s*['""]" + [regex]::Escape($constant.Name) + "['""]")) { continue }
        $setArguments = @('config', 'set', $constant.Name, $constant.Value, '--type=constant')
        if ($constant.Raw) { $setArguments += '--raw' }
        & $wpScript @setArguments
        if ($LASTEXITCODE -ne 0) { throw ("wp config set {0} failed (exit code {1})." -f $constant.Name, $LASTEXITCODE) }
        $added++
    }
    Write-Host ("wp-config.php is in place; {0} missing constant(s) added, existing values left as they are." -f $added)
    $dbHost = [regex]::Match($configText, "define\s*\(\s*['""]DB_HOST['""]\s*,\s*['""]([^'""]*)['""]")
    if ($dbHost.Success -and $dbHost.Groups[1].Value -ne "${SaraHost}:$SaraDbPort") {
        Write-Warning ("wp-config.php has DB_HOST {0}, but this copy's MySQL listens on {1}:{2}." -f $dbHost.Groups[1].Value, $SaraHost, $SaraDbPort)
    }
}

$muDir = Join-Path $SaraWpDir 'wp-content\mu-plugins'
$muTarget = Join-Path $muDir 'sara-local-dev.php'
$muSource = Join-Path $SaraRepo 'shop\dev\mu-plugins\sara-local-dev.php'
if (-not (Test-Path -LiteralPath $muTarget)) {
    if (-not (Test-Path -LiteralPath $muDir)) { New-Item -ItemType Directory -Path $muDir | Out-Null }
    Copy-Item -LiteralPath $muSource -Destination $muTarget
    Write-Host 'Copied the local-development mu-plugin.'
} elseif ((Get-FileHash -LiteralPath $muTarget).Hash -ne (Get-FileHash -LiteralPath $muSource).Hash) {
    Write-Warning "$muTarget differs from shop\dev\mu-plugins\sara-local-dev.php; left as is. Compare the two."
} else {
    Write-Host 'The local-development mu-plugin is in place.'
}

# 8. WordPress install -----------------------------------------------------------------------------------------
Write-SaraStep 'WordPress install'
& $wpScript core is-installed
if ($LASTEXITCODE -eq 0) {
    Write-Host 'WordPress is already installed; the admin account was not touched.'
    $siteUrlNow = @(& $wpScript option get siteurl 2>$null)
    if ($LASTEXITCODE -eq 0 -and $siteUrlNow.Count -gt 0 -and ([string]$siteUrlNow[0]).Trim() -ne $SaraWebUrl) {
        Write-Warning ("WordPress's address is {0}, but this copy's web server listens on {1}." -f ([string]$siteUrlNow[0]).Trim(), $SaraWebUrl)
    }
} else {
    $password = New-SaraSecret -Length 24 -Alphabet $passwordAlphabet
    & $wpScript core install "--url=$SaraWebUrl" '--title=Sara Medical Center' "--admin_user=$SaraAdminUser" "--admin_email=$SaraAdminEmail" "--admin_password=$password" '--skip-email'
    if ($LASTEXITCODE -ne 0) { throw "wp core install failed (exit code $LASTEXITCODE)." }
    $credentials = @(
        'Sara shop, local development copy. Never commit or share this file.',
        "Admin: $SaraWebUrl/wp-admin/",
        "User: $SaraAdminUser",
        "Password: $password",
        ''
    ) -join "`r`n"
    Write-SaraTextFile -FilePath $SaraCredentials -Text $credentials
    $password = $null
    Write-Host "Created the admin user $SaraAdminUser. The password is in $SaraCredentials (not printed here)."
}

# 9. Plugins ---------------------------------------------------------------------------------------------------
Write-SaraStep 'Plugins'
$pluginsDir = Join-Path $SaraWpDir 'wp-content\plugins'
$phpVersionText = [string](& $php.Exe -n -r 'echo PHP_VERSION;')
$phpVersion = [version](($phpVersionText -replace '[^0-9.].*$', '') -replace '\.$', '')
# Main plugin file of each plugin (woo-poly-integration names it __init__.php).
$pluginMainFiles = @{ 'woocommerce' = 'woocommerce.php'; 'polylang' = 'polylang.php'; 'woo-poly-integration' = '__init__.php' }
foreach ($slug in @('woocommerce', 'polylang', 'woo-poly-integration')) {
    $pluginDir = Join-Path $pluginsDir $slug
    $mainFile = $pluginMainFiles[$slug]
    if (Test-Path -LiteralPath (Join-Path $pluginDir $mainFile)) {
        Write-Host "$slug is in place."
        continue
    }
    if (-not $ZipDir) { throw "Plugin $slug is missing. Pass -ZipDir with $slug.<version>.zip from wordpress.org." }
    $below = $null
    if ($slug -eq 'woo-poly-integration' -and $phpVersion -lt [version]'8.3') { $below = [version]'1.7' }
    $zip = Find-SaraPluginZip -Folder $ZipDir -Slug $slug -Below $below
    if (-not $zip) {
        $note = ''
        if ($null -ne $below) { $note = " below version $below (PHP $phpVersionText)" }
        throw "No $slug zip$note was found in $ZipDir."
    }
    if (Test-Path -LiteralPath $pluginDir) {
        throw "$pluginDir exists but has no $mainFile. Move it away and run setup.ps1 again."
    }
    $unzipDir = Join-Path $SaraRunDir ('unzip-' + $slug + '-' + [guid]::NewGuid().ToString('N').Substring(0, 8))
    Expand-SaraZip -ZipPath $zip -Destination $unzipDir
    $inner = Join-Path $unzipDir $slug
    if (-not (Test-Path -LiteralPath (Join-Path $inner $mainFile))) { throw "$zip does not hold $slug\$mainFile." }
    Move-Item -LiteralPath $inner -Destination $pluginDir
    Remove-Item -LiteralPath $unzipDir -Recurse -Force
    Write-Host ("Unpacked {0}" -f (Split-Path $zip -Leaf))
}
foreach ($slug in @('woocommerce', 'polylang', 'woo-poly-integration')) {
    & $wpScript plugin is-active $slug
    if ($LASTEXITCODE -eq 0) { Write-Host "$slug is active."; continue }
    & $wpScript plugin activate $slug
    if ($LASTEXITCODE -ne 0) { throw "Could not activate $slug (exit code $LASTEXITCODE)." }
}

if ($LanguagePacks) {
    Write-SaraStep 'Language packs (download)'
    $packCommands = @(
        @('language', 'core', 'install', 'ar', 'he_IL'),
        @('language', 'plugin', 'install', 'woocommerce', 'ar', 'he_IL'),
        @('language', 'plugin', 'install', 'polylang', 'ar', 'he_IL')
    )
    foreach ($packArguments in $packCommands) {
        & $wpScript @packArguments
        if ($LASTEXITCODE -ne 0) { Write-Warning ("wp {0} failed (exit code {1}). Without the packs, WordPress and WooCommerce texts stay in English." -f ($packArguments -join ' '), $LASTEXITCODE) }
    }
}

# 10. Junctions to the repository, then the seed ---------------------------------------------------------------
Write-SaraStep 'Theme and plugin from the repository'
$links = @(
    @{ Link = (Join-Path $SaraWpDir 'wp-content\themes\sara-shop'); Target = (Join-Path $SaraRepo 'shop\wp-content\themes\sara-shop') },
    @{ Link = (Join-Path $SaraWpDir 'wp-content\plugins\sara-shop-core'); Target = (Join-Path $SaraRepo 'shop\wp-content\plugins\sara-shop-core') }
)
foreach ($link in $links) {
    if (-not (Test-Path -LiteralPath $link.Target)) {
        Write-Warning ("{0} does not exist yet; no junction made." -f $link.Target)
        continue
    }
    if (Test-Path -LiteralPath $link.Link) {
        $item = Get-Item -LiteralPath $link.Link -Force
        $linkType = [string]$item.LinkType
        if ($linkType -eq 'Junction' -or $linkType -eq 'SymbolicLink') {
            $current = [string]@($item.Target)[0]
            if (Test-SaraSamePath $current $link.Target) {
                Write-Host ("{0} points to the repository." -f $link.Link)
            } else {
                Write-Warning ("{0} points to {1}, not to {2}; left as is." -f $link.Link, $current, $link.Target)
            }
        } else {
            Write-Warning ("{0} is a real folder, not a junction to the repository; left as is." -f $link.Link)
        }
        continue
    }
    New-Item -ItemType Junction -Path $link.Link -Target $link.Target | Out-Null
    Write-Host ("Linked {0} -> {1}" -f $link.Link, $link.Target)
}

& $wpScript option get sara_page_terms *> $null
$alreadySeeded = ($LASTEXITCODE -eq 0)
if ($SkipSeed) {
    Write-SaraStep 'Seed skipped (-SkipSeed). Run shop\scripts\seed.ps1 when ready.'
} elseif ($alreadySeeded) {
    Write-SaraStep 'The store is already seeded. To seed again run shop\scripts\seed.ps1 (it resets seeded texts, prices and stock).'
} else {
    $skipThemeNow = [bool]$SkipTheme
    if (-not $skipThemeNow -and -not (Test-Path -LiteralPath (Join-Path $SaraWpDir 'wp-content\themes\sara-shop\style.css'))) {
        Write-Warning 'The sara-shop theme has no style.css yet: seeding without activating it (as with -SkipTheme).'
        $skipThemeNow = $true
    }
    & (Join-Path $PSScriptRoot 'seed.ps1') -SkipTheme:$skipThemeNow -User $SaraAdminUser
}

Write-Host ''
Write-Host 'Setup finished.' -ForegroundColor Green
Write-Host "Store:   $SaraWebUrl/ar/  ($SaraWebUrl/he/, $SaraWebUrl/en/)"
Write-Host "Admin:   $SaraWebUrl/wp-admin/ (user and password: $SaraCredentials)"
Write-Host "Mailpit: $SaraMailUrl/"
