# ========================
# Build & Release Script for TicketHub Android (PowerShell)
# ========================
# Usage: 
#   .\build-release.ps1           - Build and run on Android
#   .\build-release.ps1 -SkipRun  - Build only (skip Android run)
#   .\build-release.ps1 -IOS      - Build app + sync + upload ./public to DEV (no Android build)
# ========================

param(
    [switch]$SkipRun = $false,
    [switch]$IOS = $false
)

# Stop on errors
$ErrorActionPreference = "Stop"

# Set JAVA_HOME directly (update path if needed)
$env:JAVA_HOME = "C:\Program Files\Eclipse Adoptium\jdk-21.0.9.10-hotspot"
$env:ANDROID_HOME = "C:\Users\start\AppData\Local\Android\Sdk"
$env:ANDROID_SDK_ROOT = "C:\Users\start\AppData\Local\Android\Sdk"
$env:PATH = "$env:JAVA_HOME\bin;" + $env:PATH
java -version

Set-Location "D:\SimpleAI\htdocs\dev.simpleai.co.il\vue"

Write-Host "1. Building Vue app..."
npm run build:app

Write-Host "2. Syncing Capacitor..."
npx cap sync

if ($IOS) {
    $sshKey = "C:\Users\$env:USERNAME\.ssh\id_ed25519"
    $server = "simpleai-dev@188.191.147.62"
    $remotePublicPath = "/home/simpleai-dev/htdocs/dev.simpleai.co.il/vue/public"

    if (-not (Test-Path ".\public")) {
        Write-Error "Local ./public folder was not found after build."
        exit 1
    }

    if (-not (Test-Path $sshKey)) {
        Write-Error "SSH key was not found at $sshKey"
        exit 1
    }

    Write-Host "3. IOS mode: uploading ./public to DEV server..."
    ssh -i $sshKey $server "mkdir -p $remotePublicPath && rm -rf $remotePublicPath/*"
    if ($LASTEXITCODE -ne 0) {
        Write-Error "Failed to prepare remote public folder."
        exit $LASTEXITCODE
    }

    scp -i $sshKey -r ".\public\." "${server}:${remotePublicPath}/"
    if ($LASTEXITCODE -ne 0) {
        Write-Error "Failed to upload ./public to DEV server."
        exit $LASTEXITCODE
    }

    Write-Host "Done! IOS mode completed (build + sync + upload)."
    exit 0
}

Write-Host "2.5. Regenerating app icons..."
npx @capacitor/assets generate --android

if (-not $SkipRun) {
    Write-Host "3. Running Android app..."
    npx cap run android
}
else {
    Write-Host "3. Skipping Android run (build only mode)..."
}

Write-Host "4. Moving to android folder..."
Set-Location "./android"

# Ensure local.properties exists (lost after cap add android)
$localProps = ".\local.properties"
if (-not (Test-Path $localProps)) {
    $sdkPath = "$env:LOCALAPPDATA\Android\Sdk" -replace '\\', '/'
    "sdk.dir=$sdkPath" | Set-Content $localProps -Encoding UTF8
    Write-Host "Created local.properties with sdk.dir=$sdkPath"
}

Write-Host "5. Assembling RELEASE APK..."
.\gradlew.bat assembleRelease
if ($LASTEXITCODE -ne 0) {
    Write-Error "assembleRelease failed with exit code $LASTEXITCODE"
    Set-Location ".."
    exit $LASTEXITCODE
}

Write-Host "6. Assembling RELEASE BUNDLE (AAB)..."
.\gradlew.bat bundleRelease
if ($LASTEXITCODE -ne 0) {
    Write-Error "bundleRelease failed with exit code $LASTEXITCODE"
    Set-Location ".."
    exit $LASTEXITCODE
}

Write-Host "Done! APK and AAB created in:"
Write-Host "- APK: app/build/outputs/apk/release/app-release.apk"
Write-Host "- AAB: app/build/outputs/bundle/release/app-release.aab"

Set-Location ".."
