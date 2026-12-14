# shop/scripts/wp.ps1: WP-CLI for the store's local copy.
#
# Examples (from the repository root):
#   .\shop\scripts\wp.ps1 plugin list
#   .\shop\scripts\wp.ps1 option get siteurl
#   .\shop\scripts\wp.ps1 db export C:/backups/sara-shop.sql --default-character-set=utf8mb4
#   "<?php echo 1;" | .\shop\scripts\wp.ps1 eval-file -
#
# Every argument goes to WP-CLI unchanged; --path is added for you. Inside SQL, prefer single quotes: Windows
# PowerShell 5.1 does not pass double quotes inside an argument through to programs reliably.
# From another shell: powershell -NoProfile -File shop\scripts\wp.ps1 plugin list (a lone "-" argument, as in
# "eval-file -", only works inside PowerShell: powershell -File takes it for a parameter name).
# MySQL's bin folder is put on PATH for this call only (wp db export and import need mysqldump and mysql).
# The exit code is WP-CLI's.

$ErrorActionPreference = 'Stop'
. (Join-Path $PSScriptRoot '_config.ps1')

$wp = Get-SaraWpCommand
$allArguments = @($wp.Arguments) + @($args)

$savedPath = $env:PATH
$savedPhprc = $env:PHPRC
$savedOutputEncoding = $OutputEncoding
try {
    $mysql = Get-SaraMySql
    if (Test-Path -LiteralPath $mysql.Bin) { $env:PATH = $mysql.Bin + ';' + $env:PATH }
} catch {
    Write-Warning ("MySQL tools are not on PATH for this call: " + $_.Exception.Message)
}
$env:PHPRC = $SaraConfDir

# Text piped into this script inside PowerShell goes to WP-CLI's standard input (for --extra-php, eval-file - and so
# on). Started as "powershell -File wp.ps1 ..." from a program that redirects standard input (Git Bash, an IDE task,
# CI), PowerShell reports pipeline input too, but that input is the process's own standard input: then (no command
# line text) nothing is forwarded and WP-CLI inherits the standard input. Keep the automatic input variable out of
# this file's text: a script that names it makes "powershell -File" wait for its standard input to end before it
# exits (forever, with an input that stays open), so it is read by name below.
$forwardInput = $MyInvocation.ExpectingInput -and [bool]$MyInvocation.Line

$code = 1
$utf8 = Enter-SaraUtf8
$ErrorActionPreference = 'Continue'
try {
    $global:LASTEXITCODE = 1
    if ($forwardInput) {
        $OutputEncoding = New-Object System.Text.UTF8Encoding -ArgumentList $false
        $pipelineInput = $ExecutionContext.SessionState.PSVariable.GetValue('input')
        $pipelineInput | & $wp.Exe $allArguments
    } else {
        & $wp.Exe $allArguments
    }
    $code = [int]$global:LASTEXITCODE
} finally {
    $ErrorActionPreference = 'Stop'
    $OutputEncoding = $savedOutputEncoding
    Exit-SaraUtf8 $utf8
    $env:PATH = $savedPath
    $env:PHPRC = $savedPhprc
}
exit $code
