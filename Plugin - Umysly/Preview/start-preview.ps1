# Starts a local preview of the statistics section with dummy data and opens it in the browser.
# Needs PHP on the PATH (the same PHP that runs Tests\run.php). Stop it with Ctrl+C.
# Works in Windows PowerShell 5.1 and PowerShell 7.

param([int]$Port = 8765)

$php = Get-Command php -ErrorAction SilentlyContinue
if (-not $php) {
    Write-Error 'PHP was not found on the PATH.'
    exit 1
}

$url = "http://127.0.0.1:$Port/"
Write-Host "Preview: $url  (dummy data, Ctrl+C stops it)"
# Open the browser a moment after the server below has started.
$null = Start-Job -ScriptBlock { param($address) Start-Sleep -Seconds 1; Start-Process $address } -ArgumentList $url
& $php.Source -S "127.0.0.1:$Port" -t $PSScriptRoot (Join-Path $PSScriptRoot 'router.php')
