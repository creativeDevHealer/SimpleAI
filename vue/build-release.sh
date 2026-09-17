#!/bin/bash
# ========================
# Build & Release Script for TicketHub Android
# ========================

set -e  # stop on errors

# echo "1. Building Vue web..."
# npm run build:web

echo "1. Building Vue app..."
npm run build:app

echo "2. Syncing Capacitor..."
npx cap sync

cd android

# echo "4. Cleaning Gradle..."# ./gradlew clean


echo "4. Assembling RELEASE APK..."
./gradlew assembleRelease

echo "5. Assembling RELEASE BUNDLE (AAB)..."
./gradlew bundleRelease

echo "Done! APK and AAB created in:"
echo "- APK: app/build/outputs/apk/release/app-release.apk"
echo "- AAB: app/build/outputs/bundle/release/app-release.aab"
