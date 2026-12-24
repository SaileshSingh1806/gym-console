# Windows PowerShell 5.1; run under the same Windows account used for setup.
param([switch]$Configure)
$ErrorActionPreference = 'Stop'
$root = Join-Path $env:LOCALAPPDATA 'GymDeskHub-TeamOffice'
New-Item -ItemType Directory -Force $root | Out-Null
$config = Join-Path $root 'config.xml'
if ($Configure) {
    $exe = (Read-Host 'Full path to extracted SBXPCSampleCSharp.exe').Trim('"')
    if (!(Test-Path -LiteralPath $exe -PathType Leaf)) { throw 'SDK executable missing' }
    $ip = Read-Host 'Device IP'
    $api = (Read-Host 'HTTPS bridge base URL (ending /api/v1/devices/bridge)').TrimEnd('/')
    if ($api -notmatch '^https://[^/?#]+/.*api/v1/devices/bridge$') { throw 'HTTPS bridge URL required' }
    $secret = Read-Host 'Tenant bridge secret' -AsSecureString
    if ($secret.Length -lt 20) { throw 'Invalid secret length' }
    @{Exe=$exe; IP=$ip; Api=$api; Secret=$secret} | Export-Clixml -LiteralPath $config
    Write-Host 'Configuration saved for this Windows account.'
    return
}
$c = Import-Clixml -LiteralPath $config
$mutex = New-Object System.Threading.Mutex($false,'Local\GymDeskHubTeamOfficePolling')
try { $locked = $mutex.WaitOne(0) } catch [System.Threading.AbandonedMutexException] { $locked = $true }
if (!$locked) { $mutex.Dispose(); return }
try {
    $ErrorActionPreference = 'Stop'
    Set-Location (Split-Path -Parent $c.Exe)
    $env:PATH = "$PWD;$env:PATH"
    $a = [Reflection.Assembly]::LoadFrom($c.Exe)
    $sdk = $a.GetType('sbxpc.SBXPCDLL',$true)
    $flags = [Reflection.BindingFlags]'Public,NonPublic,Static'
    $connect = $sdk.GetMethod('ConnectTcpip',$flags)
    $read = $sdk.GetMethod('ReadAllGLogData',$flags)
    $get = $sdk.GetMethod('GetAllGLogData',$flags)
    $disconnect = $sdk.GetMethod('Disconnect',$flags)
    $rows = @()
    $readError = $null
    try {
    if (!$connect.Invoke($null,[object[]]@(1,[string]$c.IP,5005,0))) { throw 'Device connection failed' }
    try {
        if (!$read.Invoke($null,[object[]]@(1))) { throw 'Device read failed' }
        $rows = @(
            while ($true) {
                $p = [object[]]@(1,0,0,0,0,0,0,0,0,0,0)
                if (!$get.Invoke($null,$p)) { break }
                $date = [datetime]::new($p[5],$p[6],$p[7],$p[8],$p[9],$p[10])
                @{machine_user_id=[string]$p[2]; punch_time=$date.ToString('yyyy-MM-dd HH:mm:ss'); verification_mode=[string]$p[4]}
            }
        )
    } finally { $disconnect.Invoke($null,[object[]]@(1)) }
    } catch { $readError = $_; $rows = @() }
    # Persist each successful read before upload; pending files survive offline periods.
    if ($rows.Count) {
        $pending = Join-Path $root ("pending-"+[guid]::NewGuid()+".json")
        ConvertTo-Json -Depth 4 -InputObject $rows | Set-Content -LiteralPath "$pending.tmp" -Encoding UTF8
        Move-Item -LiteralPath "$pending.tmp" -Destination $pending
    }
    $secret = (New-Object PSCredential('bridge',$c.Secret)).GetNetworkCredential().Password
    [Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
    $total = 0
    foreach ($file in Get-ChildItem -LiteralPath $root -Filter 'pending-*.json' | Sort-Object LastWriteTime) {
        # Windows PowerShell 5.1 emits a JSON array as one pipeline object.
        $decoded = ConvertFrom-Json -InputObject (Get-Content -Raw -LiteralPath $file.FullName)
        $batch = @(foreach ($row in $decoded) {
            if ([string]::IsNullOrWhiteSpace([string]$row.machine_user_id) -or [string]::IsNullOrWhiteSpace([string]$row.punch_time)) { throw 'Invalid queued attendance row; queue retained' }
            @{machine_user_id=[string]$row.machine_user_id; punch_time=[string]$row.punch_time; verification_mode=[string]$row.verification_mode}
        })
        $batch = @($batch | Sort-Object { $_['punch_time'] })
        for ($i=0; $i -lt $batch.Count; $i+=500) {
            $end = [Math]::Min($i+499,$batch.Count-1)
            $part = @($batch[$i..$end])
            $body = ConvertTo-Json -InputObject @{punches=@($part)} -Depth 5 -Compress
            $res = Invoke-RestMethod -Uri ($c.Api+'/staff-punches') -Method Post -Headers @{'X-Bridge-Secret'=$secret} -ContentType 'application/json' -Body $body -TimeoutSec 30
            if (!$res.success -or ([int]$res.inserted+[int]$res.duplicates) -ne $part.Count) { throw 'Upload not fully confirmed' }
            $total += $part.Count
        }
        Remove-Item -LiteralPath $file.FullName
    }
    if ($readError) { throw $readError }
    Add-Content (Join-Path $root 'sync.log') "$(Get-Date -Format s) OK read=$($rows.Count) confirmed=$total"
    Write-Host "Read $($rows.Count); confirmed $total"
} catch {
    Add-Content (Join-Path $root 'sync.log') "$(Get-Date -Format s) ERROR $($_.Exception.GetType().Name)"
    throw
} finally { $mutex.ReleaseMutex(); $mutex.Dispose() }
