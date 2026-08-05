<?php
/**
 * This page contains bootstraping logic required on all pages in MEng. It is automatically included
 * in the `.htaccess` file at the root of the website using the `php_value auto_prepend_file` setting.
 */

use DataAccess\UsersDao;
use Model\User;

session_start();

$logdate = date("My") . "PHP.log";
ini_set("error_log", __DIR__ . "/.private/logs/" . $logdate);
ini_set("log_errors", 1);
error_reporting(E_ALL);

define('PUBLIC_FILES', __DIR__);

include PUBLIC_FILES . '/lib/autoload.php';

// Load configuration
$configManager = new Util\ConfigManager(__DIR__);

$dbConn = DataAccess\DatabaseConnection::FromConfig($configManager->getDatabaseConfig());

try {
    $logFileName = $configManager->getLogFilePath() . date('MY') . ".log";
    $logger = new Util\Logger($logFileName, $configManager->getLogLevel());
} catch (\Exception $e) {
    $logger = null;
}

// Set $_SESSION variables to be for this site
include PUBLIC_FILES . '/lib/authenticate.php';

$isLoggedIn = isset($_SESSION['userID']) && !empty($_SESSION['userID']);

/**
 * Verifies that the current user holds the given access level, redirecting to the landing page if not.
 *
 * This MUST be called before any output is written to the response (i.e. before including
 * `modules/header.php`), since it redirects with `header()` and headers cannot be sent once the
 * response body has started.
 *
 * Note that `$logger` and `$configManager` are pulled in with `global`: PHP functions do not inherit
 * the enclosing file's scope, so the variables defined above are not otherwise visible here.
 *
 * Admins are permitted everywhere.
 *
 * @param string $level the required access level: `admin`, `reviewer`, or `student`
 * @return bool true if the user is permitted; otherwise the request is terminated
 */
function validatePermission($level) {
    global $logger, $configManager;

    $isLoggedIn = !empty($_SESSION['userID']);
    $isAdmin = $isLoggedIn && !empty($_SESSION['userIsAdmin']);

    switch ($level) {
        case 'admin':
            $allowed = $isAdmin;
            break;
        case 'reviewer':
            $allowed = $isAdmin || ($isLoggedIn && !empty($_SESSION['userIsReviewer']));
            break;
        case 'student':
            $allowed = $isAdmin || ($isLoggedIn && !empty($_SESSION['userIsStudent']));
            break;
        default:
            $allowed = false;
    }

    if ($allowed) {
        return true;
    }

    if ($logger) {
        $logger->info('Permission denied: required level \'' . $level . '\' for user '
            . ($_SESSION['userID'] ?? 'none') . ' (' . ($_SESSION['userType'] ?? 'not logged in') . ')');
    }

    // If output has already started we cannot redirect, so fail closed rather than render the page.
    if (headers_sent($file, $line)) {
        if ($logger) {
            $logger->error("validatePermission('$level') called after output started at $file:$line; "
                . 'move the call above the header include');
        }
        exit();
    }

    // Redirect locations found from base url so multiple domains work
    try {
        $target = rtrim($configManager->getBaseUrl(), '/') . '/index.php';
    } catch (\Throwable $e) {
        // Relative to the current directory, which is where index.php lives
        $target = 'index.php';
    }

    header('Location: ' . $target);
    exit();
}

