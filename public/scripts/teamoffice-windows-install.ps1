param([switch]$Resume)
$ErrorActionPreference = 'Stop'
$root = Join-Path $env:LOCALAPPDATA 'GymDeskHub-TeamOffice'
$script = Join-Path $root 'teamoffice-windows-poll.ps1'
New-Item -ItemType Directory -Force $root | Out-Null
Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'teamoffice-windows-poll.ps1') -Destination $script -Force
if (!$Resume) { & $script -Configure } else { Unblock-File -LiteralPath $script }
& $script
$engine = Join-Path $PSHOME 'powershell.exe'
$action = New-ScheduledTaskAction -Execute $engine -Argument ('-NoProfile -NonInteractive -ExecutionPolicy RemoteSigned -File "'+$script+'"')
$trigger = New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(5) -RepetitionInterval (New-TimeSpan -Minutes 5)
$logon = New-ScheduledTaskTrigger -AtLogOn -User ([Security.Principal.WindowsIdentity]::GetCurrent().Name)
$settings = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -ExecutionTimeLimit (New-TimeSpan -Minutes 4)
Register-ScheduledTask -TaskName 'GymDeskHub TeamOffice Polling' -Action $action -Trigger @($trigger,$logon) -Settings $settings -User ([Security.Principal.WindowsIdentity]::GetCurrent().Name) -RunLevel Limited -Force | Out-Null
Write-Host 'Installed. Keep laptop awake and signed into this Windows account.'
