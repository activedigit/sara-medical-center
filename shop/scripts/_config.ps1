# shop/scripts/_config.ps1: shared settings and helpers for the scripts that run the store's local copy.
# Dot-source it from the other scripts:  . (Join-Path $PSScriptRoot '_config.ps1')
# Works in Windows PowerShell 5.1 and PowerShell 7. Keep this file ASCII only: 5.1 reads files without a BOM
# in the ANSI code page.
#
# Folders:
#   repository     two levels above this folder
#   local copy     $env:SARA_SHOP_DEV, or a folder named sara-shop-local next to the repository
#   service builds $env:SARA_LIGHTNING, or %APPDATA%\Local\lightning-services (installed by Local)
#
# Ports (see "Ports" below): SARA_WEB_PORT, SARA_DB_PORT, SARA_MAIL_UI_PORT and SARA_SMTP_PORT choose them when
# setup.ps1 creates a local copy; the copy then keeps them in conf\ports.ini.

Set-StrictMode -Version 2.0

$SaraRepo = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..\..')).TrimEnd('\')
if ($env:SARA_SHOP_DEV) {
    $SaraDev = $ExecutionContext.SessionState.Path.GetUnresolvedProviderPathFromPSPath($env:SARA_SHOP_DEV)
} else {
    $SaraDev = Join-Path (Split-Path $SaraRepo -Parent) 'sara-shop-local'
}
$SaraDev = [System.IO.Path]::GetFullPath($SaraDev).TrimEnd('\')

# The local copy holds the database, uploads and an admin password: it must never sit inside the repository.
if (($SaraDev + '\').StartsWith($SaraRepo + '\', [System.StringComparison]::OrdinalIgnoreCase)) {
    throw "The local copy ($SaraDev) must live outside the repository ($SaraRepo). Set SARA_SHOP_DEV to another folder."
}

$SaraHost = '127.0.0.1'
$SaraDbName = 'sara_shop'
$SaraAdminUser = 'sara-admin'
$SaraAdminEmail = 'admin@sara-shop.test'

$SaraConfDir = Join-Path $SaraDev 'conf'
$SaraPortsFile = Join-Path $SaraConfDir 'ports.ini'
$SaraPhpIni = Join-Path $SaraConfDir 'php.ini'
$SaraMyIni = Join-Path $SaraConfDir 'my.ini'
$SaraRouter = Join-Path $SaraConfDir 'router.php'
$SaraLogDir = Join-Path $SaraDev 'logs'
$SaraRunDir = Join-Path $SaraDev 'run'
$SaraMailDir = Join-Path $SaraDev 'mail'
$SaraMailDb = Join-Path $SaraMailDir 'mailpit.db'
$SaraMySqlDir = Join-Path $SaraDev 'mysql'
$SaraDataDir = Join-Path $SaraMySqlDir 'data'
$SaraBinDir = Join-Path $SaraDev 'bin'
$SaraWpCli = Join-Path $SaraBinDir 'wp-cli.phar'
$SaraWpDir = Join-Path $SaraDev 'wordpress'
$SaraSnapshotDir = Join-Path $SaraDev 'snapshots'
$SaraCredentials = Join-Path $SaraDev 'CREDENTIALS.local.txt'

if ($env:SARA_LIGHTNING) {
    $SaraLightning = $ExecutionContext.SessionState.Path.GetUnresolvedProviderPathFromPSPath($env:SARA_LIGHTNING)
} else {
    $SaraLightning = Join-Path $env:APPDATA 'Local\lightning-services'
}

function ConvertTo-SaraSlashPath {
    param([string]$Path)
    return ($Path -replace '\\', '/')
}

function Test-SaraSamePath {
    param([string]$First, [string]$Second)
    if (-not $First -or -not $Second) { return $false }
    $a = [System.IO.Path]::GetFullPath(($First -replace '^\\\\\?\\', '')).TrimEnd('\')
    $b = [System.IO.Path]::GetFullPath(($Second -replace '^\\\\\?\\', '')).TrimEnd('\')
    return [string]::Equals($a, $b, [System.StringComparison]::OrdinalIgnoreCase)
}

# Reads "key = value" or key="value" from an ini file; $null when the file or the key is missing.
function Get-SaraIniValue {
    param([string]$IniPath, [string]$Key)
    if (-not (Test-Path -LiteralPath $IniPath)) { return $null }
    $pattern = '^\s*' + [regex]::Escape($Key) + '\s*=\s*"?([^";]*?)"?\s*$'
    foreach ($line in [System.IO.File]::ReadAllLines($IniPath)) {
        $m = [regex]::Match($line, $pattern)
        if ($m.Success) { return $m.Groups[1].Value }
    }
    return $null
}

# Ports ---------------------------------------------------------------------------------------------------------
# A new local copy takes its ports from SARA_WEB_PORT, SARA_DB_PORT, SARA_MAIL_UI_PORT and SARA_SMTP_PORT, else from
# the defaults below. setup.ps1 records them in conf\ports.ini and writes them into conf\my.ini, conf\php.ini,
# wp-config.php (DB_HOST, SARA_SMTP_PORT) and WordPress's address, so from then on the recorded ports win and a
# variable that disagrees is ignored with a warning (start.ps1 and stop.ps1 show it). A copy made before
# conf\ports.ini existed keeps the MySQL port of its conf\my.ini.
function ConvertTo-SaraPortNumber {
    param([string]$Text, [string]$Source)
    $number = 0
    if (-not [int]::TryParse($Text.Trim(), [ref]$number) -or $number -lt 1 -or $number -gt 65535) {
        throw "$Source must be a port number from 1 to 65535, not '$Text'."
    }
    return $number
}

function Get-SaraPort {
    param([string]$Key, [string]$EnvName, [int]$Default, [string]$FallbackIni, [string]$FallbackKey)
    $fromEnv = $null
    $envText = [string][System.Environment]::GetEnvironmentVariable($EnvName)
    if ($envText.Trim()) { $fromEnv = ConvertTo-SaraPortNumber -Text $envText -Source $EnvName }

    $recorded = $null
    $recordedIn = $SaraPortsFile
    $recordedText = Get-SaraIniValue -IniPath $SaraPortsFile -Key $Key
    if (-not $recordedText -and -not (Test-Path -LiteralPath $SaraPortsFile) -and $FallbackIni) {
        $recordedText = Get-SaraIniValue -IniPath $FallbackIni -Key $FallbackKey
        $recordedIn = $FallbackIni
    }
    if ($recordedText) { $recorded = ConvertTo-SaraPortNumber -Text $recordedText -Source "$Key in $recordedIn" }

    if ($null -ne $recorded) {
        $note = $null
        if ($null -ne $fromEnv -and $fromEnv -ne $recorded) {
            $note = "{0}={1} is ignored: this local copy uses port {2} ({3}). Moving a copy to other ports is described in shop\README.md." -f $EnvName, $fromEnv, $recorded, $recordedIn
        }
        return [pscustomobject]@{ Value = $recorded; Note = $note }
    }
    if ($null -ne $fromEnv) { return [pscustomobject]@{ Value = $fromEnv; Note = $null } }
    return [pscustomobject]@{ Value = $Default; Note = $null }
}

$SaraPortNotes = @()
$saraPortWeb = Get-SaraPort -Key 'web' -EnvName 'SARA_WEB_PORT' -Default 8095
$saraPortDb = Get-SaraPort -Key 'db' -EnvName 'SARA_DB_PORT' -Default 10199 -FallbackIni $SaraMyIni -FallbackKey 'port'
$saraPortMailUi = Get-SaraPort -Key 'mail_ui' -EnvName 'SARA_MAIL_UI_PORT' -Default 8025
$saraPortSmtp = Get-SaraPort -Key 'smtp' -EnvName 'SARA_SMTP_PORT' -Default 1025
foreach ($saraPortInfo in @($saraPortWeb, $saraPortDb, $saraPortMailUi, $saraPortSmtp)) {
    if ($saraPortInfo.Note) { $SaraPortNotes += $saraPortInfo.Note }
}
$SaraWebPort = [int]$saraPortWeb.Value
$SaraDbPort = [int]$saraPortDb.Value
$SaraMailUiPort = [int]$saraPortMailUi.Value
$SaraSmtpPort = [int]$saraPortSmtp.Value
$SaraPorts = [ordered]@{ web = $SaraWebPort; db = $SaraDbPort; mail_ui = $SaraMailUiPort; smtp = $SaraSmtpPort }
if (@($SaraPorts.Values | Sort-Object -Unique).Count -ne $SaraPorts.Count) {
    throw ("The ports must all differ: web {0}, MySQL {1}, Mailpit {2}, SMTP {3}." -f $SaraWebPort, $SaraDbPort, $SaraMailUiPort, $SaraSmtpPort)
}
$SaraWebUrl = "http://${SaraHost}:$SaraWebPort"
$SaraMailUrl = "http://${SaraHost}:$SaraMailUiPort"

function Write-SaraPortNotes {
    foreach ($note in $SaraPortNotes) { Write-Warning $note }
}

# Newest build folder named <name>-<major>.<minor>.<patch>[+<n>] whose bin\win64 holds the given program.
function Find-SaraBuild {
    param([string]$Name, [int]$WantMajor = -1, [int]$WantMinor = -1, [string]$Program)
    if (-not (Test-Path -LiteralPath $SaraLightning)) {
        throw "Service builds were not found in $SaraLightning. Install Local (it brings PHP, MySQL and Mailpit), or set SARA_LIGHTNING to its lightning-services folder."
    }
    $pattern = '^' + [regex]::Escape($Name) + '-(\d+)\.(\d+)\.(\d+)(?:\+(\d+))?$'
    $best = $null
    foreach ($dir in @(Get-ChildItem -LiteralPath $SaraLightning -Directory)) {
        $m = [regex]::Match($dir.Name, $pattern)
        if (-not $m.Success) { continue }
        $vMajor = [int]$m.Groups[1].Value
        $vMinor = [int]$m.Groups[2].Value
        if ($WantMajor -ge 0 -and $vMajor -ne $WantMajor) { continue }
        if ($WantMinor -ge 0 -and $vMinor -ne $WantMinor) { continue }
        $vBuild = 0
        if ($m.Groups[4].Success) { $vBuild = [int]$m.Groups[4].Value }
        $version = New-Object System.Version -ArgumentList $vMajor, $vMinor, ([int]$m.Groups[3].Value), $vBuild
        $root = Join-Path $dir.FullName 'bin\win64'
        $exe = Join-Path $root $Program
        if (-not (Test-Path -LiteralPath $exe)) { continue }
        if ($null -eq $best -or $version -gt $best.Version) {
            $best = [pscustomobject]@{ Name = $dir.Name; Root = $root; Exe = $exe; Version = $version }
        }
    }
    if ($null -eq $best) {
        $wanted = $Name
        if ($WantMajor -ge 0) { $wanted += " $WantMajor" }
        if ($WantMinor -ge 0) { $wanted += ".$WantMinor" }
        throw "No $wanted build with bin\win64\$Program was found in $SaraLightning. Install it through Local, or set SARA_LIGHTNING."
    }
    return $best
}

# PHP: the build conf\php.ini already points at (so extension DLLs always match), else the newest PHP 8.
function Get-SaraPhp {
    $extDir = Get-SaraIniValue -IniPath $SaraPhpIni -Key 'extension_dir'
    if ($extDir) {
        $root = Split-Path ($extDir -replace '/', '\') -Parent
        $exe = Join-Path $root 'php.exe'
        if (-not (Test-Path -LiteralPath $exe)) {
            throw "conf\php.ini uses the PHP build in $root, but php.exe is not there. Point extension_dir at an installed build, or rename conf\php.ini and run setup.ps1 again."
        }
        $buildName = Split-Path (Split-Path (Split-Path $root -Parent) -Parent) -Leaf
        return [pscustomobject]@{ Name = $buildName; Root = $root; Exe = $exe; Version = $null }
    }
    return Find-SaraBuild -Name 'php' -WantMajor 8 -Program 'php.exe'
}

# MySQL: the build conf\my.ini already uses (the data folder must stay on it), else the newest MySQL 8.0.
function Get-SaraMySql {
    $base = Get-SaraIniValue -IniPath $SaraMyIni -Key 'basedir'
    if ($base) {
        $root = ($base -replace '/', '\').TrimEnd('\')
        $buildName = Split-Path (Split-Path (Split-Path $root -Parent) -Parent) -Leaf
    } else {
        $build = Find-SaraBuild -Name 'mysql' -WantMajor 8 -WantMinor 0 -Program 'bin\mysqld.exe'
        $root = $build.Root
        $buildName = $build.Name
    }
    $bin = Join-Path $root 'bin'
    $server = Join-Path $bin 'mysqld.exe'
    if (-not (Test-Path -LiteralPath $server)) {
        throw "MySQL was not found in $root (conf\my.ini basedir). Point basedir at an installed MySQL 8.0 build."
    }
    return [pscustomobject]@{
        Name   = $buildName
        Root   = $root
        Bin    = $bin
        Server = $server
        Client = (Join-Path $bin 'mysql.exe')
        Admin  = (Join-Path $bin 'mysqladmin.exe')
    }
}

function Get-SaraMailpit {
    return Find-SaraBuild -Name 'mailpit' -Program 'mailpit.exe'
}

function Test-SaraPort {
    param([int]$Port)
    $listeners = [System.Net.NetworkInformation.IPGlobalProperties]::GetIPGlobalProperties().GetActiveTcpListeners()
    foreach ($endpoint in $listeners) {
        if ($endpoint.Port -eq $Port) { return $true }
    }
    return $false
}

# PID of the process listening on a TCP port, or $null.
function Get-SaraPortOwner {
    param([int]$Port)
    try {
        $connection = Get-NetTCPConnection -State Listen -LocalPort $Port -ErrorAction Stop | Select-Object -First 1
        if ($connection) { return [int]$connection.OwningProcess }
    } catch {
        # Fall back to netstat below (older systems, or the NetTCPIP module is unavailable).
    }
    foreach ($line in @(& netstat.exe -ano -p TCP 2>$null)) {
        # Listening sockets have a remote address ending in :0; the state word itself is localized.
        $m = [regex]::Match([string]$line, '^\s*TCP\s+\S+:(\d+)\s+\S+:0\s+\S+\s+(\d+)\s*$')
        if ($m.Success -and [int]$m.Groups[1].Value -eq $Port) { return [int]$m.Groups[2].Value }
    }
    return $null
}

# Quotes one argument the way Windows programs split their command line (for Start-Process).
function ConvertTo-SaraArgument {
    param([string]$Value)
    if ($Value.Length -gt 0 -and $Value -notmatch '[\s"]') { return $Value }
    $escaped = [regex]::Replace($Value, '(\\*)"', '$1$1\"')
    $escaped = [regex]::Replace($escaped, '(\\+)$', '$1$1')
    return '"' + $escaped + '"'
}

function Join-SaraArguments {
    param([string[]]$ArgumentList)
    return (@($ArgumentList | ForEach-Object { ConvertTo-SaraArgument $_ }) -join ' ')
}

# Switches the console to UTF-8 for Arabic and Hebrew output; returns what to restore.
function Enter-SaraUtf8 {
    $saved = $null
    try {
        $saved = [Console]::OutputEncoding
        [Console]::OutputEncoding = New-Object System.Text.UTF8Encoding -ArgumentList $false
    } catch {
        $saved = $null
    }
    return $saved
}

function Exit-SaraUtf8 {
    param($Saved)
    if ($null -ne $Saved) {
        try { [Console]::OutputEncoding = $Saved } catch { }
    }
}

# Runs a program, shows its output (stderr included) and returns its exit code.
function Invoke-SaraNative {
    param(
        [Parameter(Mandatory = $true)][string]$FilePath,
        [string[]]$ArgumentList = @()
    )
    if (-not (Test-Path -LiteralPath $FilePath)) { throw "$FilePath was not found." }
    $savedPreference = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    $utf8 = Enter-SaraUtf8
    try {
        $global:LASTEXITCODE = 1
        & $FilePath @ArgumentList 2>&1 | ForEach-Object { [string]$_ } | Out-Host
        return [int]$global:LASTEXITCODE
    } finally {
        Exit-SaraUtf8 $utf8
        $ErrorActionPreference = $savedPreference
    }
}

# Runs a program quietly and returns its exit code and standard output lines (standard error is dropped).
function Invoke-SaraNativeCapture {
    param(
        [Parameter(Mandatory = $true)][string]$FilePath,
        [string[]]$ArgumentList = @()
    )
    if (-not (Test-Path -LiteralPath $FilePath)) { throw "$FilePath was not found." }
    $savedPreference = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $global:LASTEXITCODE = 1
        $lines = @(& $FilePath @ArgumentList 2>$null | ForEach-Object { [string]$_ })
        return [pscustomobject]@{ ExitCode = [int]$global:LASTEXITCODE; Output = $lines }
    } finally {
        $ErrorActionPreference = $savedPreference
    }
}

# Command line of a process, or $null when Windows does not tell (another user's or an elevated process).
function Get-SaraProcessCommandLine {
    param([int]$ProcessId)
    try {
        $cim = Get-CimInstance -ClassName Win32_Process -Filter ("ProcessId = {0}" -f $ProcessId) -ErrorAction Stop
        if ($cim -and $cim.CommandLine) { return [string]$cim.CommandLine }
    } catch { }
    return $null
}

# Processes that the given process started from the same program (MySQL 8.0 on Windows runs its server as a child
# of the process that was launched: the child is the one that listens on the port).
function Get-SaraChildProcessIds {
    param([int]$ProcessId, [string]$ExePath, [datetime]$NotBefore)
    $ids = @()
    try {
        foreach ($child in @(Get-CimInstance -ClassName Win32_Process -Filter ("ParentProcessId = {0}" -f $ProcessId) -ErrorAction Stop)) {
            if (-not (Test-SaraSamePath ([string]$child.ExecutablePath) $ExePath)) { continue }
            if ($child.CreationDate -and $child.CreationDate -lt $NotBefore.AddSeconds(-2)) { continue }
            $ids += [int]$child.ProcessId
        }
    } catch { }
    return $ids
}

# Data folder of the MySQL server that answers on this copy's MySQL port, or $null when it does not answer.
function Get-SaraMySqlDataDir {
    param($MySql)
    $result = Invoke-SaraNativeCapture -FilePath $MySql.Client -ArgumentList @(('--defaults-file=' + (ConvertTo-SaraSlashPath $SaraMyIni)), "--host=$SaraHost", "--port=$SaraDbPort", '--connect-timeout=5', '-N', '-B', '-r', '-e', 'SELECT @@datadir')
    if ($result.ExitCode -ne 0 -or @($result.Output).Count -lt 1) { return $null }
    return ([string]@($result.Output)[0]).Trim()
}

# PHP and arguments that run WP-CLI against the local copy (used by wp.ps1).
function Get-SaraWpCommand {
    foreach ($required in @($SaraPhpIni, $SaraWpCli, $SaraWpDir)) {
        if (-not (Test-Path -LiteralPath $required)) {
            throw "$required is missing. Run shop\scripts\setup.ps1 first."
        }
    }
    $php = Get-SaraPhp
    return [pscustomobject]@{
        Exe       = $php.Exe
        Arguments = @('-c', $SaraPhpIni, '-d', 'opcache.enable_cli=0', '-d', 'memory_limit=1024M', '-d', 'display_errors=stderr', $SaraWpCli, "--path=$SaraWpDir")
    }
}

function Write-SaraTextFile {
    param([string]$FilePath, [string]$Text)
    [System.IO.File]::WriteAllText($FilePath, $Text, (New-Object System.Text.UTF8Encoding -ArgumentList $false))
}
