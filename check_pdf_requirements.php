<?php

/**
 * PDF Generation Requirements Checker
 * 
 * הרץ את הסקריפט הזה כדי לבדוק שכל הדרישות להפקת PDF קיימות בשרת
 * 
 * הרצה: php check_pdf_requirements.php
 */

echo "=== PDF Generation Requirements Checker ===\n\n";

$errors = [];
$warnings = [];
$info = [];

// 1. בדיקת PHP Version
echo "1. PHP Version: ";
$phpVersion = PHP_VERSION;
$info[] = "PHP Version: $phpVersion";
if (version_compare($phpVersion, '7.4.0', '>=')) {
    echo "✓ $phpVersion (OK)\n";
} else {
    $errors[] = "PHP version must be 7.4 or higher";
    echo "✗ $phpVersion (Too old)\n";
}

// 2. בדיקת Composer
echo "\n2. Checking Composer:\n";
$composerPath = trim(shell_exec('which composer'));
if ($composerPath) {
    echo "   ✓ Composer found at: $composerPath\n";
    $composerVersion = trim(shell_exec('composer --version 2>&1'));
    echo "   Version: $composerVersion\n";
} else {
    $warnings[] = "Composer not found in PATH";
    echo "   ✗ Composer not found\n";
}

// 3. בדיקת Node.js
echo "\n3. Checking Node.js:\n";
$nodePaths = ['/usr/bin/node', '/usr/local/bin/node', trim(shell_exec('which node'))];
$nodeFound = false;
foreach ($nodePaths as $path) {
    if ($path && file_exists($path)) {
        echo "   ✓ Node.js found at: $path\n";
        $nodeVersion = trim(shell_exec("$path --version 2>&1"));
        echo "   Version: $nodeVersion\n";
        $nodeFound = true;
        break;
    }
}
if (!$nodeFound) {
    $errors[] = "Node.js not found. Required for Browsershot/Puppeteer";
    echo "   ✗ Node.js not found\n";
}

// 4. בדיקת NPM
echo "\n4. Checking NPM:\n";
$npmPaths = ['/usr/bin/npm', '/usr/local/bin/npm', trim(shell_exec('which npm'))];
$npmFound = false;
foreach ($npmPaths as $path) {
    if ($path && file_exists($path)) {
        echo "   ✓ NPM found at: $path\n";
        $npmVersion = trim(shell_exec("$path --version 2>&1"));
        echo "   Version: $npmVersion\n";
        $npmFound = true;
        break;
    }
}
if (!$npmFound) {
    $errors[] = "NPM not found. Required for Browsershot/Puppeteer";
    echo "   ✗ NPM not found\n";
}

// 5. בדיקת Chrome/Chromium
echo "\n5. Checking Chrome/Chromium:\n";
$chromePaths = [
    '/usr/bin/chromium-browser',
    '/usr/bin/chromium',
    '/usr/bin/google-chrome',
    '/usr/bin/google-chrome-stable',
    '/snap/bin/chromium',
    trim(shell_exec('which chromium-browser')),
    trim(shell_exec('which chromium')),
    trim(shell_exec('which google-chrome'))
];

$chromeFound = false;
foreach ($chromePaths as $path) {
    if ($path && file_exists($path)) {
        echo "   ✓ Chrome/Chromium found at: $path\n";
        $chromeVersion = trim(shell_exec("$path --version 2>&1"));
        echo "   Version: $chromeVersion\n";

        // בדיקת הרצה
        $testRun = shell_exec("$path --headless --disable-gpu --dump-dom https://www.google.com 2>&1");
        if (strpos($testRun, '<html') !== false) {
            echo "   ✓ Chrome can run in headless mode\n";
        } else {
            $warnings[] = "Chrome found but cannot run in headless mode";
            echo "   ⚠ Chrome found but may have issues:\n";
            echo "   " . substr($testRun, 0, 200) . "...\n";
        }

        $chromeFound = true;
        break;
    }
}
if (!$chromeFound) {
    $errors[] = "Chrome/Chromium not found. Required for PDF generation";
    echo "   ✗ Chrome/Chromium not found\n";
}

// 6. בדיקת GD Library (לכיווץ תמונות)
echo "\n6. Checking GD Library:\n";
if (extension_loaded('gd')) {
    echo "   ✓ GD Library is loaded\n";
    $gdInfo = gd_info();
    echo "   GD Version: " . $gdInfo['GD Version'] . "\n";
    echo "   JPEG Support: " . ($gdInfo['JPEG Support'] ? 'Yes' : 'No') . "\n";
    echo "   PNG Support: " . ($gdInfo['PNG Support'] ? 'Yes' : 'No') . "\n";
} else {
    $warnings[] = "GD Library not loaded. Image compression may not work";
    echo "   ⚠ GD Library not loaded\n";
}

// 7. בדיקת Browsershot Package
echo "\n7. Checking Browsershot Package:\n";
$vendorPath = __DIR__ . '/vendor/spatie/browsershot';
if (is_dir($vendorPath)) {
    echo "   ✓ Browsershot package installed\n";
    $composerJson = json_decode(file_get_contents(__DIR__ . '/composer.json'), true);
    $version = $composerJson['require']['spatie/browsershot'] ?? 'Unknown';
    echo "   Version requirement: $version\n";
} else {
    $errors[] = "Browsershot package not installed. Run: composer require spatie/browsershot";
    echo "   ✗ Browsershot package not installed\n";
}

// 8. בדיקת Puppeteer (דרך NPM)
echo "\n8. Checking Puppeteer:\n";
$puppeteerPath = __DIR__ . '/node_modules/puppeteer';
if (is_dir($puppeteerPath)) {
    echo "   ✓ Puppeteer package installed locally\n";
} else {
    // בדוק global
    $globalCheck = shell_exec('npm list -g puppeteer 2>&1');
    if (strpos($globalCheck, 'puppeteer@') !== false) {
        echo "   ✓ Puppeteer installed globally\n";
        echo "   " . trim($globalCheck) . "\n";
    } else {
        $warnings[] = "Puppeteer not found. Browsershot will try to install it automatically";
        echo "   ⚠ Puppeteer not found (will be installed by Browsershot if needed)\n";
    }
}

// 9. בדיקת הרשאות תיקיות
echo "\n9. Checking Directory Permissions:\n";
$dirsToCheck = [
    __DIR__ . '/writable/logs' => 'Logs directory',
    __DIR__ . '/public/uploads' => 'Uploads directory',
    __DIR__ . '/public/uploads/temp' => 'Temp directory',
    __DIR__ . '/public/uploads/pdfs' => 'PDFs directory',
    '/tmp' => 'System temp directory'
];

foreach ($dirsToCheck as $dir => $name) {
    if (is_dir($dir)) {
        if (is_writable($dir)) {
            echo "   ✓ $name is writable\n";
        } else {
            $errors[] = "$name exists but is not writable";
            echo "   ✗ $name is NOT writable\n";
        }
    } else {
        $warnings[] = "$name does not exist";
        echo "   ⚠ $name does not exist (will be created)\n";
    }
}

// 10. בדיקת PHP Extensions נדרשות
echo "\n10. Checking Required PHP Extensions:\n";
$requiredExtensions = [
    'curl' => 'Required for HTTP requests',
    'json' => 'Required for JSON handling',
    'mbstring' => 'Required for multi-byte string handling',
    'fileinfo' => 'Required for file type detection',
];

foreach ($requiredExtensions as $ext => $purpose) {
    if (extension_loaded($ext)) {
        echo "   ✓ $ext is loaded ($purpose)\n";
    } else {
        $errors[] = "$ext extension not loaded. $purpose";
        echo "   ✗ $ext is NOT loaded\n";
    }
}

// 11. בדיקת Memory Limit
echo "\n11. Checking PHP Configuration:\n";
$memoryLimit = ini_get('memory_limit');
echo "   Memory Limit: $memoryLimit\n";
$memoryBytes = returnBytes($memoryLimit);
if ($memoryBytes < 134217728) { // 128MB
    $warnings[] = "Memory limit is low. Recommended: 256M or higher";
    echo "   ⚠ Memory limit is low (Recommended: 256M+)\n";
} else {
    echo "   ✓ Memory limit is adequate\n";
}

$maxExecutionTime = ini_get('max_execution_time');
echo "   Max Execution Time: $maxExecutionTime seconds\n";
if ($maxExecutionTime > 0 && $maxExecutionTime < 120) {
    $warnings[] = "Max execution time is low. PDF generation may timeout";
    echo "   ⚠ Max execution time is low (Recommended: 120s+)\n";
} else {
    echo "   ✓ Max execution time is adequate\n";
}

// 12. בדיקת xdg-utils (נדרש ל-Chromium בלינוקס)
echo "\n12. Checking Linux Dependencies:\n";
if (PHP_OS_FAMILY === 'Linux') {
    $xdgCheck = shell_exec('which xdg-settings 2>&1');
    if ($xdgCheck && trim($xdgCheck) !== '') {
        echo "   ✓ xdg-utils installed\n";
    } else {
        $warnings[] = "xdg-utils not found. May cause Chrome issues on Linux";
        echo "   ⚠ xdg-utils not found (install: apt-get install xdg-utils)\n";
    }

    // בדיקת fonts
    $fontsCheck = shell_exec('fc-list 2>&1');
    if ($fontsCheck && strlen($fontsCheck) > 100) {
        echo "   ✓ System fonts installed\n";
    } else {
        $warnings[] = "System fonts may be missing";
        echo "   ⚠ System fonts may be missing (install: apt-get install fonts-liberation)\n";
    }
} else {
    echo "   ⓘ Not running on Linux - skipping Linux-specific checks\n";
}

// סיכום
echo "\n" . str_repeat("=", 50) . "\n";
echo "SUMMARY:\n";
echo str_repeat("=", 50) . "\n";

if (empty($errors)) {
    echo "✓ No critical errors found!\n";
} else {
    echo "✗ ERRORS (" . count($errors) . "):\n";
    foreach ($errors as $error) {
        echo "  - $error\n";
    }
}

if (!empty($warnings)) {
    echo "\n⚠ WARNINGS (" . count($warnings) . "):\n";
    foreach ($warnings as $warning) {
        echo "  - $warning\n";
    }
}

if (empty($errors) && empty($warnings)) {
    echo "\n🎉 All requirements met! PDF generation should work.\n";
} elseif (!empty($errors)) {
    echo "\n❌ Critical errors found. Please fix them before attempting PDF generation.\n";
    echo "\nSuggested fixes:\n";
    echo "1. Install Node.js: curl -fsSL https://deb.nodesource.com/setup_lts.x | sudo -E bash - && sudo apt-get install -y nodejs\n";
    echo "2. Install Chromium: sudo apt-get install -y chromium-browser\n";
    echo "3. Install dependencies: sudo apt-get install -y xdg-utils fonts-liberation\n";
    echo "4. Install Browsershot: composer require spatie/browsershot\n";
} else {
    echo "\n⚠ Some warnings found. PDF generation may work but could have issues.\n";
}

echo "\n" . str_repeat("=", 50) . "\n";

// Helper function
function returnBytes($val)
{
    $val = trim($val);
    $last = strtolower($val[strlen($val) - 1]);
    $val = (int)$val;
    switch ($last) {
        case 'g':
            $val *= 1024;
        case 'm':
            $val *= 1024;
        case 'k':
            $val *= 1024;
    }
    return $val;
}
