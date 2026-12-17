<?php

declare(strict_types=1);

use IRemind\Config\Database;
use IRemind\Config\Env;
use IRemind\Controllers\CalendarApiController;
use IRemind\Controllers\DeviceApiController;
use IRemind\Controllers\RsvpController;
use IRemind\Controllers\SetupController;
use IRemind\Models\AppointmentModel;
use IRemind\Models\ReminderModel;
use IRemind\Models\TemplateModel;
use IRemind\Models\UserModel;
use IRemind\Security\Auth;

$rootDir = dirname(__DIR__);

// PSR-4 Autoloader (works with or without running composer install)
$composerAutoload = $rootDir . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
if (is_file($composerAutoload)) {
    require_once $composerAutoload;
} else {
    require_once $rootDir . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Helpers' . DIRECTORY_SEPARATOR . 'functions.php';
    spl_autoload_register(static function (string $class) use ($rootDir): void {
        $prefix = 'IRemind\\';
        if (!str_starts_with($class, $prefix)) {
            return;
        }
        $relative = substr($class, strlen($prefix));
        $file = $rootDir . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    });
}

Env::load($rootDir . DIRECTORY_SEPARATOR . '.env');
date_default_timezone_set((string) env('APP_TIMEZONE', 'UTC'));

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$uriPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$path = '/' . trim($uriPath, '/');
if ($path === '//') {
    $path = '/';
}

// Allow PHP built-in server to serve static files directly
if (PHP_SAPI === 'cli-server' && $path !== '/') {
    $staticFile = __DIR__ . $path;
    if (is_file($staticFile)) {
        return false;
    }
}

try {
    $db = Database::connection();
    $userModel = new UserModel($db);
    $templateModel = new TemplateModel($db);
    $appointmentModel = new AppointmentModel($db);
    $reminderModel = new ReminderModel($db);
    $auth = new Auth($userModel);

    $setupController = new SetupController($userModel, $templateModel, $appointmentModel, $reminderModel);
    $calendarController = new CalendarApiController($auth, $userModel, $templateModel, $appointmentModel, $reminderModel);
    $deviceController = new DeviceApiController($auth, $userModel, $reminderModel);
    $rsvpController = new RsvpController($appointmentModel);

    // Health check
    if ($method === 'GET' && $path === '/api/health') {
        json_response(['ok' => true, 'service' => 'iRemind', 'time_utc' => utc_now()]);
        exit;
    }

    // Owner Setup & Dashboard
    if ($path === '/' && in_array($method, ['GET', 'POST'], true)) {
        $setupController->index();
        exit;
    }

    // Client RSVP Confirm / Cancel pages
    if (preg_match('#^/r/([a-fA-F0-9]+)$#', $path, $m) === 1) {
        if ($method === 'GET') {
            $rsvpController->show($m[1]);
            exit;
        }
        if ($method === 'POST') {
            $rsvpController->respond($m[1]);
            exit;
        }
    }

    // Google Calendar Add-on API
    if ($method === 'GET' && $path === '/api/calendar/me') {
        $calendarController->me();
        exit;
    }
    if ($method === 'POST' && $path === '/api/calendar/profile') {
        $calendarController->updateProfile();
        exit;
    }
    if ($method === 'POST' && $path === '/api/calendar/pairing-code') {
        $calendarController->generatePairingCode();
        exit;
    }
    if ($method === 'GET' && $path === '/api/calendar/templates') {
        $calendarController->listTemplates();
        exit;
    }
    if ($method === 'POST' && $path === '/api/calendar/templates') {
        $calendarController->createTemplate();
        exit;
    }
    if ($method === 'DELETE' && preg_match('#^/api/calendar/templates/(\d+)$#', $path, $m) === 1) {
        $calendarController->deleteTemplate((int) $m[1]);
        exit;
    }
    if ($method === 'GET' && preg_match('#^/api/calendar/events/([^/]+)$#', $path, $m) === 1) {
        $calendarController->getEvent(rawurldecode($m[1]));
        exit;
    }
    if ($method === 'POST' && preg_match('#^/api/calendar/events/([^/]+)/synced$#', $path, $m) === 1) {
        $calendarController->markEventSynced(rawurldecode($m[1]));
        exit;
    }
    if ($method === 'POST' && $path === '/api/calendar/reminders') {
        $calendarController->scheduleReminders();
        exit;
    }
    if ($method === 'DELETE' && preg_match('#^/api/calendar/reminders/(\d+)$#', $path, $m) === 1) {
        $calendarController->cancelReminder((int) $m[1]);
        exit;
    }

    // Android Companion Device API
    if ($method === 'POST' && $path === '/api/device/pair') {
        $deviceController->pair();
        exit;
    }
    if ($method === 'POST' && $path === '/api/device/heartbeat') {
        $deviceController->heartbeat();
        exit;
    }
    if ($method === 'GET' && $path === '/api/device/poll') {
        $deviceController->poll();
        exit;
    }
    if ($method === 'POST' && $path === '/api/device/ack') {
        $deviceController->ack();
        exit;
    }

    if (str_starts_with($path, '/api/')) {
        json_response(['ok' => false, 'error' => 'Endpoint not found.'], 404);
        exit;
    }

    render_view('error', [
        'pageTitle' => '404 Not Found - iRemind',
        'heading' => 'Page Not Found',
        'message' => 'The page you requested does not exist.',
    ], 404);
} catch (Throwable $e) {
    $debug = strtolower((string) env('APP_DEBUG', 'false')) === 'true';
    if (str_starts_with($path, '/api/')) {
        json_response([
            'ok' => false,
            'error' => $debug ? $e->getMessage() : 'Internal server error.',
        ], 500);
        exit;
    }
    render_view('error', [
        'pageTitle' => 'Server Error - iRemind',
        'heading' => 'Something went wrong',
        'message' => $debug ? $e->getMessage() : 'Please try again later.',
    ], 500);
}
