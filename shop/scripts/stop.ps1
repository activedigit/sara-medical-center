<#
.SYNOPSIS
Stops the local copy's services that start.ps1 started.

.DESCRIPTION
Only processes recorded in <local copy>\run\*.pid are touched, and only while the PID still belongs to the same
program started at the same time (together with the processes it started from the same program: MySQL 8.0 runs
its server as a child of the process start.ps1 launched). Anything else on the ports (for example a copy started
by hand or by Local) is left running. When the launched process has ended on its own but a process it started
still runs (MySQL's server outlives its launcher), that process is stopped as well. MySQL is shut down cleanly with
mysqladmin first; Mailpit and PHP are ended directly.

.EXAMPLE
.\shop\scripts\stop.ps1
#>
[CmdletBinding()]
param()

$ErrorActionPreference = 'Stop'
. (Join-Path $PSScriptRoot '_config.ps1')
Write-SaraPortNotes

function Get-SaraProcessPath {
    param($Process)
    try {
        if ($Process.Path) { return [string]$Process.Path }
    } catch { }
    try {
        $cim = Get-CimInstance -ClassName Win32_Process -Filter ("ProcessId = {0}" -f $Process.Id) -ErrorAction Stop
        if ($cim -and $cim.ExecutablePath) { return [string]$cim.ExecutablePath }
    } catch { }
    return $null
}

$labels = @{ php = 'PHP web server'; mailpit = 'Mailpit'; mysql = 'MySQL' }

foreach ($key in @('php', 'mailpit', 'mysql')) {
    $label = $labels[$key]
    $pidFile = Join-Path $SaraRunDir ($key + '.pid')
    if (-not (Test-Path -LiteralPath $pidFile)) {
        Write-Host "${label}: not started by start.ps1 (no PID file), left alone."
        continue
    }

    $lines = @([System.IO.File]::ReadAllLines($pidFile))
    $id = 0
    if ($lines.Count -lt 2 -or -not [int]::TryParse($lines[0].Trim(), [ref]$id)) {
        Write-Warning "${label}: $pidFile is unreadable; removed it, stopped nothing."
        Remove-Item -LiteralPath $pidFile -Force
        continue
    }
    $expectedExe = $lines[1].Trim()
    $recordedStart = $null
    if ($lines.Count -ge 3 -and $lines[2].Trim()) {
        try {
            $recordedStart = [datetime]::Parse($lines[2].Trim(), [System.Globalization.CultureInfo]::InvariantCulture, [System.Globalization.DateTimeStyles]::RoundtripKind).ToUniversalTime()
        } catch {
            $recordedStart = $null  # start time not readable: the program path check below has to do
        }
    }

    $process = Get-Process -Id $id -ErrorAction SilentlyContinue
    if ($null -ne $process) {
        $actualExe = Get-SaraProcessPath $process
        if (-not (Test-SaraSamePath $actualExe $expectedExe)) {
            Write-Warning "${label}: PID $id now belongs to another program ($actualExe); left it alone and removed the PID file."
            Remove-Item -LiteralPath $pidFile -Force
            continue
        }
        $sameStart = $true
        if ($null -ne $recordedStart) {
            try {
                $sameStart = [Math]::Abs(($process.StartTime.ToUniversalTime() - $recordedStart).TotalSeconds) -lt 2
            } catch {
                $sameStart = $true  # start time not readable: the program path check above has to do
            }
        }
        if (-not $sameStart) {
            Write-Warning "${label}: PID $id was started at another time than the one recorded; left it alone and removed the PID file."
            Remove-Item -LiteralPath $pidFile -Force
            continue
        }
        $children = @(Get-SaraChildProcessIds -ProcessId $id -ExePath $expectedExe -NotBefore $process.StartTime)
    } else {
        # The launched process is gone, but what it started can outlive it (MySQL's server keeps running and keeps
        # the port when only the launched process ends). Windows still lists such a process under the old parent PID:
        # same program, started after the recorded start time.
        $children = @()
        if ($null -ne $recordedStart) {
            $children = @(Get-SaraChildProcessIds -ProcessId $id -ExePath $expectedExe -NotBefore $recordedStart.ToLocalTime())
        }
        if ($children.Count -eq 0) {
            Write-Host "${label}: PID $id is not running any more."
            Remove-Item -LiteralPath $pidFile -Force
            continue
        }
        Write-Host ("{0}: PID {1} is not running any more, but the process it started is (PID {2})." -f $label, $id, ($children -join ', '))
    }

    if ($key -eq 'mysql') {
        $owner = Get-SaraPortOwner $SaraDbPort
        if ($null -ne $owner -and ($owner -eq $id -or $children -contains $owner)) {
            Write-Host 'MySQL: shutting down cleanly...'
            # Wait for the launched process (it ends once its server has ended), or for the server when it is gone.
            $waitOn = $process
            if ($null -eq $waitOn) { $waitOn = Get-Process -Id $owner -ErrorAction SilentlyContinue }
            $mysql = Get-SaraMySql
            $code = Invoke-SaraNative -FilePath $mysql.Admin -ArgumentList @(('--defaults-file=' + (ConvertTo-SaraSlashPath $SaraMyIni)), "--host=$SaraHost", "--port=$SaraDbPort", '--default-character-set=utf8mb4', 'shutdown')
            if ($code -eq 0) {
                if ($null -ne $waitOn -and -not $waitOn.WaitForExit(60000)) {
                    Write-Warning 'MySQL: still running 60 seconds after mysqladmin shutdown; ending the process instead.'
                }
            } else {
                Write-Warning "MySQL: mysqladmin shutdown failed (exit code $code); ending the process instead."
            }
        } elseif ($null -ne $owner) {
            Write-Warning "MySQL: port $SaraDbPort belongs to PID $owner, which start.ps1 did not start; that server is left running."
        }
    }

    # The launched process first (so it cannot start a new child), then what it started.
    if ($null -ne $process) {
        $process.Refresh()
        if (-not $process.HasExited) {
            Stop-Process -Id $id -Force
            [void]$process.WaitForExit(15000)
        }
    }
    foreach ($childId in $children) {
        $child = Get-Process -Id $childId -ErrorAction SilentlyContinue
        if ($null -ne $child -and -not $child.HasExited) {
            Stop-Process -Id $childId -Force
            [void]$child.WaitForExit(15000)
            Write-Host "${label}: ended its child process (PID $childId)."
        }
    }
    Remove-Item -LiteralPath $pidFile -Force
    Write-Host "${label}: stopped (PID $id)."
}
