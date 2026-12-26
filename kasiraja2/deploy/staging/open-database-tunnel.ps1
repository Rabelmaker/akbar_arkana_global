param([int]$LocalPort = 13306)
$ErrorActionPreference = 'Stop'
$repo = (Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$cache = Join-Path $repo '.cache'
New-Item -ItemType Directory -Force $cache | Out-Null
$pidFile = Join-Path $cache 'rejify-db-tunnel.pid'
if (Test-Path $pidFile) {
    $existingPid = [int](Get-Content $pidFile)
    $existing = Get-Process -Id $existingPid -ErrorAction SilentlyContinue
    if ($existing -and $existing.ProcessName -eq 'ssh') {
        Write-Output "Tunnel already running: 127.0.0.1:$LocalPort (PID $existingPid)"
        exit 0
    }
}
$sshTarget = 'ubuntu@43.173.11.96'
$databaseIp = (& ssh -o BatchMode=yes -o ConnectTimeout=8 -o StrictHostKeyChecking=yes $sshTarget 'sudo docker inspect rejify-staging-db-1 --format "{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}"').Trim()
if ($LASTEXITCODE -ne 0 -or $databaseIp -notmatch '^172\.20\.\d{1,3}\.\d{1,3}$') {
    throw 'Cannot resolve the verified private staging database address.'
}
$arguments = @('-N','-T','-o','BatchMode=yes','-o','StrictHostKeyChecking=yes','-o','ExitOnForwardFailure=yes','-o','ServerAliveInterval=30','-o','ServerAliveCountMax=3','-L',"127.0.0.1:${LocalPort}:${databaseIp}:3306",$sshTarget)
$process = Start-Process -FilePath 'ssh.exe' -ArgumentList $arguments -WindowStyle Hidden -PassThru -RedirectStandardError (Join-Path $cache 'rejify-db-tunnel.log')
Start-Sleep -Seconds 2
$process.Refresh()
if ($process.HasExited) { throw 'SSH tunnel did not start. Check .cache/rejify-db-tunnel.log.' }
$process.Id | Set-Content $pidFile
Write-Output "Tunnel ready: 127.0.0.1:$LocalPort (PID $($process.Id))"
