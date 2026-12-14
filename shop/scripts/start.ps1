<#
.SYNOPSIS
Starts the store's local copy: MySQL, Mailpit and PHP's built-in web server.

.DESCRIPTION
A service whose port already listens is left alone. For MySQL and the web server that is only accepted when the
program on the port belongs to this local copy (MySQL with this copy's data folder, PHP serving this copy's
wordpress folder); anything else on those ports stops the script, so the copy never works on another copy's
database. Any Mailpit on the mail ports is fine: the store's mail then goes to that Mailpit.
Every process this script starts gets a PID file in <local copy>\run (PID, program path, start time); stop.ps1
stops exactly those processes and nothing else.

Ports: conf\ports.ini of the local copy (written by setup.ps1), see shop\README.md.

Logs go to <local copy>\logs: <service>.out.log and <service>.err.log (replaced on every start), and MySQL's own
mysql-error.log. PHP's web server writes one line per request to php.err.log.

.EXAMPLE
.\shop\scripts\start.ps1
#>
[CmdletBinding()]
param()

$ErrorActionPreference = 'Stop'
. (Join-Path $PSScriptRoot '_config.ps1')
Write-SaraPortNotes

foreach ($required in @($SaraPhpIni, $SaraMyIni, $SaraRouter, $SaraWpDir, $SaraDataDir)) {
    if (-not (Test-Path -LiteralPath $required)) {
        throw "$required is missing. Run shop\scripts\setup.ps1 first."
    }
}
foreach ($dir in @($SaraLogDir, $SaraRunDir, $SaraMailDir)) {
    if (-not (Test-Path -LiteralPath $dir)) { New-Item -ItemType Directory -Path $dir | Out-Null }
}

$mysql = Get-SaraMySql
$mailpit = Get-SaraMailpit
$php = Get-SaraPhp

$services = @(
    [pscustomobject]@{
        Key   = 'mysql'
        Label = 'MySQL'
        Ports = @($SaraDbPort)
        Exe   = $mysql.Server
        Args  = @('--defaults-file=' + (ConvertTo-SaraSlashPath $SaraMyIni))
    },
    [pscustomobject]@{
        Key   = 'mailpit'
        Label = 'Mailpit'
        Ports = @($SaraMailUiPort, $SaraSmtpPort)
        Exe   = $mailpit.Exe
        Args  = @('--listen', "${SaraHost}:$SaraMailUiPort", '--smtp', "${SaraHost}:$SaraSmtpPort", '--database', $SaraMailDb)
    },
    [pscustomobject]@{
        Key   = 'php'
        Label = 'PHP web server'
        Ports = @($SaraWebPort)
        Exe   = $php.Exe
        Args  = @('-c', $SaraPhpIni, '-S', "${SaraHost}:$SaraWebPort", '-t', $SaraWpDir, $SaraRouter)
    }
)

# Throws unless the program listening on a service's port belongs to this local copy.
function Assert-SaraOwnService {
    param($Service)
    $port = $Service.Ports[0]
    if ($Service.Key -eq 'mysql') {
        $dataDir = Get-SaraMySqlDataDir -MySql $mysql
        if ($dataDir -and (Test-SaraSamePath $dataDir $SaraDataDir)) { return }
        $what = 'it did not answer as root without a password'
        if ($dataDir) { $what = "its data folder is $dataDir" }
        throw ("Port {0} is taken by a MySQL server that is not this local copy's ({1}). Stop that server, or create this copy on other ports (SARA_DB_PORT, see shop\README.md)." -f $port, $what)
    }
    if ($Service.Key -eq 'php') {
        $owner = Get-SaraPortOwner $port
        $commandLine = $null
        if ($owner) { $commandLine = Get-SaraProcessCommandLine $owner }
        if (-not $commandLine) {
            Write-Warning ("{0}: could not read the command line of the program on port {1} (PID {2}); make sure it serves {3}." -f $Service.Label, $port, $owner, $SaraWpDir)
            return
        }
        $normalized = $commandLine -replace '/', '\'
        if ($normalized.IndexOf($SaraWpDir, [System.StringComparison]::OrdinalIgnoreCase) -ge 0) { return }
        throw ("Port {0} is taken by another program (PID {1}: {2}), not by this local copy's web server. Stop it, or create this copy on other ports (SARA_WEB_PORT, see shop\README.md)." -f $port, $owner, $commandLine)
    }
}

foreach ($service in $services) {
    $busy = @($service.Ports | Where-Object { Test-SaraPort $_ })
    if ($busy.Count -gt 0) {
        if ($busy.Count -lt @($service.Ports).Count) {
            Write-Warning ("{0}: port {1} is taken but not the others; {0} was not started. Free the port or stop the other program." -f $service.Label, ($busy -join ', '))
        } else {
            Assert-SaraOwnService $service
            $note = ''
            if ($service.Key -eq 'mailpit') { $note = ' The store''s mail goes to that Mailpit.' }
            Write-Host ("{0}: {1}:{2} already listens, left as is.{3}" -f $service.Label, $SaraHost, $service.Ports[0], $note)
        }
        continue
    }

    $pidFile = Join-Path $SaraRunDir ($service.Key + '.pid')
    $outLog = Join-Path $SaraLogDir ($service.Key + '.out.log')
    $errLog = Join-Path $SaraLogDir ($service.Key + '.err.log')

    $process = Start-Process -FilePath $service.Exe -ArgumentList (Join-SaraArguments $service.Args) `
        -WorkingDirectory $SaraDev -WindowStyle Hidden -PassThru `
        -RedirectStandardOutput $outLog -RedirectStandardError $errLog
    $null = $process.Handle  # keeps a handle open so the exit code stays readable

    $startedAt = ''
    try { $startedAt = $process.StartTime.ToUniversalTime().ToString('o') } catch { $startedAt = '' }
    [System.IO.File]::WriteAllLines($pidFile, [string[]]@([string]$process.Id, $service.Exe, $startedAt))

    $deadline = (Get-Date).AddSeconds(30)
    while (-not (Test-SaraPort $service.Ports[0])) {
        if ($process.HasExited) {
            Remove-Item -LiteralPath $pidFile -Force
            $exitCode = 'unknown'
            try { $exitCode = [string]$process.ExitCode } catch { }
            $hint = "$errLog and $outLog"
            if ($service.Key -eq 'mysql') { $hint = (Join-Path $SaraLogDir 'mysql-error.log') + " and $errLog" }
            throw ("{0} stopped right away (exit code {1}). See {2}." -f $service.Label, $exitCode, $hint)
        }
        if ((Get-Date) -gt $deadline) {
            throw ("{0} did not open port {1} within 30 seconds. It is still running (PID {2}): stop it with stop.ps1 and read the logs in {3}." -f $service.Label, $service.Ports[0], $process.Id, $SaraLogDir)
        }
        Start-Sleep -Milliseconds 250
    }
    Write-Host ("{0}: started (PID {1}) on {2}:{3}." -f $service.Label, $process.Id, $SaraHost, $service.Ports[0])
}

Write-Host ''
Write-Host "Store:   $SaraWebUrl/ar/"
Write-Host "Admin:   $SaraWebUrl/wp-admin/ (user and password: $SaraCredentials)"
Write-Host "Mailpit: $SaraMailUrl/"
