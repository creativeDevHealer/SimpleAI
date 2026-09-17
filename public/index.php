<?php

require __DIR__ . '/../vendor/autoload.php';

use Dotenv\Dotenv;


/*
 *---------------------------------------------------------------
 * CHECK PHP VERSION
 *---------------------------------------------------------------
 */

$minPhpVersion = '8.1'; // If you update this, don't forget to update `spark`.
if (version_compare(PHP_VERSION, $minPhpVersion, '<')) {
    $message = sprintf(
        'Your PHP version must be %s or higher to run CodeIgniter. Current version: %s',
        $minPhpVersion,
        PHP_VERSION,
    );

    header('HTTP/1.1 503 Service Unavailable.', true, 503);
    echo $message;

    exit(1);
}

/*
 *---------------------------------------------------------------
 * SET THE CURRENT DIRECTORY
 *---------------------------------------------------------------
 */

// Path to the front controller (this file)
define('FCPATH', __DIR__ . DIRECTORY_SEPARATOR);

// Ensure the current directory is pointing to the front controller's directory
if (getcwd() . DIRECTORY_SEPARATOR !== FCPATH) {
    chdir(FCPATH);
}




/*
 *---------------------------------------------------------------
 * BOOTSTRAP THE APPLICATION
 *---------------------------------------------------------------
 * This process sets up the path constants, loads and registers
 * our autoloader, along with Composer's, loads our constants
 * and fires up an environment-specific bootstrapping.
 */

// LOAD OUR PATHS CONFIG FILE
// This is the line that might need to be changed, depending on your folder structure.
require FCPATH . '../app/Config/Paths.php';
// ^^^ Change this line if you move your application folder

$paths = new Config\Paths();

// LOAD THE FRAMEWORK BOOTSTRAP FILE
require $paths->systemDirectory . '/Boot.php';





/*
 *---------------------------------------------------------------
 * LOAD ENVIRONMENT CONFIGURATION BASED ON DOMAIN
 *---------------------------------------------------------------
 * This section checks the domain name (e.g., dev.example.com)
 * and loads the corresponding .env file for environment-specific
 * settings such as baseURL and database credentials.
 * If no specific match is found, it defaults to the standard .env file.
 */



// הגדרת נתיב לתיקיית השורש
$envPath = realpath(FCPATH . '../');

// זיהוי דומיין (dev או production)
$domain = $_SERVER['HTTP_HOST'] ?? '';

// בחירת קובץ env לפי הדומיין
$envFile = str_contains($domain, 'dev.') ? '.env.development' : '.env.production';

// בדיקה אם הקובץ קיים, ואם לא – נ fallback ל־.env רגיל
if (!file_exists("$envPath/$envFile")) {
    $envFile = '.env';
}

// טעינת הקובץ
if (file_exists("$envPath/$envFile")) {
    $dotenv = Dotenv::createImmutable($envPath, $envFile);
    $dotenv->load();

    // הכנסת הערכים גם ל־putenv ו־$_SERVER עבור תאימות מלאה
    foreach ($_ENV as $key => $value) {
        putenv("$key=$value");
        $_SERVER[$key] = $value;
    }
}


define('ENVIRONMENT', $_ENV['CI_ENVIRONMENT'] ?? 'production');



exit(CodeIgniter\Boot::bootWeb($paths));
