$ErrorActionPreference = 'Stop'
$repo = (Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$pidFile = Join-Path $repo '.cache/rejify-db-tunnel.pid'
if (-not (Test-Path $pidFile)) { Write-Output 'No recorded tunnel.'; exit 0 }
$tunnelPid = [int](Get-Content $pidFile)
$listener = Get-NetTCPConnection -State Listen -ErrorAction SilentlyContinue | Where-Object { $_.LocalAddress -eq '127.0.0.1' -and $_.OwningProcess -eq $tunnelPid }
$process = Get-Process -Id $tunnelPid -ErrorAction SilentlyContinue
if ($listener -and $process -and $process.ProcessName -eq 'ssh') {
    Stop-Process -Id $tunnelPid
    Write-Output 'Database SSH tunnel closed.'
} else { Write-Output 'Recorded tunnel is no longer active; no other process was stopped.' }
Remove-Item -LiteralPath $pidFile
