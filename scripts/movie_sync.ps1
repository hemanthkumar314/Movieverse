param(
    [switch]$Install,
    [string]$Php = (Join-Path $env:USERPROFILE 'xampp\php\php.exe')
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$phpPath = (Get-Command $Php -CommandType Application).Source
if ($Install) {
    $name = 'Movieverse Movie Catalog Sync'
    $shell = Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'
    $arguments = '-NoProfile -NonInteractive -WindowStyle Hidden -ExecutionPolicy Bypass -File "{0}" -Php "{1}"' -f $PSCommandPath, $phpPath
    $action = New-ScheduledTaskAction -Execute $shell -Argument $arguments -WorkingDirectory $root
    $trigger = New-ScheduledTaskTrigger -Daily -At '7:00 AM'
    $settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -MultipleInstances IgnoreNew -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries `
        -RestartCount 2 -RestartInterval (New-TimeSpan -Minutes 15) -ExecutionTimeLimit (New-TimeSpan -Minutes 30)
    $principal = New-ScheduledTaskPrincipal -UserId ([Security.Principal.WindowsIdentity]::GetCurrent().Name) -LogonType Interactive
    Register-ScheduledTask -TaskName $name -Action $action -Trigger $trigger -Settings $settings -Principal $principal -Force | Out-Null
    Start-ScheduledTask -TaskName $name
    Write-Output 'Movieverse sync scheduled daily at 7 AM and queued for an initial run.'
    exit
}

$logDirectory = Join-Path $root '.local'
New-Item -Path $logDirectory -ItemType Directory -Force | Out-Null
$log = Join-Path $logDirectory 'movie-sync.log'
$stderr = Join-Path $logDirectory 'movie-sync-error.log'
try {
    $process = Start-Process -FilePath $phpPath -ArgumentList 'scripts/sync_movies.php' -WorkingDirectory $root `
        -RedirectStandardOutput $log -RedirectStandardError $stderr -WindowStyle Hidden -Wait -PassThru
    exit $process.ExitCode
} catch {
    $_.Exception.Message | Set-Content -LiteralPath $stderr -Encoding UTF8
    exit 1
}
