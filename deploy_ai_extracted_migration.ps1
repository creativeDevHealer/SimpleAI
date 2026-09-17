# Upload migration and run it on DEV server

$sshKey = "C:\Users\$env:USERNAME\.ssh\id_ed25519"
$server = "simpleai-dev@188.191.147.62"
$remotePath = "/home/simpleai-dev/htdocs/dev.simpleai.co.il"

Write-Host "📤 Uploading migration file..." -ForegroundColor Cyan
scp -i $sshKey "app\Database\Migrations\2026-03-23-120000_AddAiExtractedToResponseReports.php" "${server}:${remotePath}/app/Database/Migrations/"

Write-Host "📤 Uploading run script..." -ForegroundColor Cyan
scp -i $sshKey "run_migrate_ai_extracted.sh" "${server}:${remotePath}/"

Write-Host "🚀 Running migration..." -ForegroundColor Yellow
ssh -i $sshKey $server "bash ${remotePath}/run_migrate_ai_extracted.sh"

Write-Host "✅ Done!" -ForegroundColor Green
