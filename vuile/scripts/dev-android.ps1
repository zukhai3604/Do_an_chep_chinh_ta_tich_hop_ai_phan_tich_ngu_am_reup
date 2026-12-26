# Chay app Android emulator — API local Laradock (nginx port 80)
Set-Location $PSScriptRoot\..

Write-Host "API: http://10.0.2.2/api  (Laradock nginx tren may host)" -ForegroundColor Cyan
Write-Host "Dam bao Laradock dang chay: cd laradock; docker compose up -d nginx mysql" -ForegroundColor Yellow
Write-Host ""

flutter devices
Write-Host ""

flutter run -d android --dart-define=API_BASE_URL=http://10.0.2.2/api
