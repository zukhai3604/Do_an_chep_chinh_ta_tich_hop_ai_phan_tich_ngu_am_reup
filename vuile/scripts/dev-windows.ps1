# Chay app tren Windows desktop — API local Laradock
Set-Location $PSScriptRoot\..

Write-Host "API: http://localhost/api  (Laradock nginx port 80)" -ForegroundColor Cyan
Write-Host ""

flutter run -d windows --dart-define=API_BASE_URL=http://localhost/api
