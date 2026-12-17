<?php

declare(strict_types=1);

use IRemind\Config\Database;
use IRemind\Config\Env;
use IRemind\Models\AppointmentModel;
use IRemind\Models\ReminderModel;
use IRemind\Models\TemplateModel;
use IRemind\Models\UserModel;

$rootDir = dirname(__DIR__);
require_once $rootDir . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Helpers' . DIRECTORY_SEPARATOR . 'functions.php';
spl_autoload_register(static function (string $class) use ($rootDir): void {
    $prefix = 'IRemind\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = $rootDir . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

// Use an isolated temporary SQLite DB for testing
$testDbPath = $rootDir . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'test_smoke.sqlite';
if (is_file($testDbPath)) {
    unlink($testDbPath);
}

putenv('DB_CONNECTION=sqlite');
putenv('DB_SQLITE_PATH=' . $testDbPath);
putenv('APP_URL=https://iremind.example.com');
Env::load($rootDir . DIRECTORY_SEPARATOR . '.env');
Database::resetForTesting();

function assert_true(bool $condition, string $label): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    echo "PASS: {$label}\n";
}

$db = Database::connection();
$users = new UserModel($db);
$templates = new TemplateModel($db);
$appointments = new AppointmentModel($db);
$reminders = new ReminderModel($db);

// 1. User creation + default templates seeding
$user = $users->create('owner@clinic.example', 'Apex Clinic', 'ApexClinic', 'America/New_York');
assert_true(str_starts_with((string) $user['api_key'], 'irm_'), 'User created with API key');
assert_true(!empty($user['pairing_code']), 'User created with initial pairing code');

$defaultTemplates = $templates->listByUser((int) $user['id']);
assert_true(count($defaultTemplates) === 3, 'Three default SMS templates seeded');

// 2. Custom template creation
$customTpl = $templates->create(
    (int) $user['id'],
    'Custom Follow-up',
    '[{{sender_name}}] Hi {{client_name}}, {{event_title}} on {{date}} at {{time}}. Map: {{maps_link}} Meet: {{video_link}} RSVP: {{rsvp_link}}',
    false
);
assert_true((int) $customTpl['id'] > 0, 'Custom template created');

// 3. Upsert appointment from Calendar
$startUtc = gmdate('Y-m-d H:i:s', time() + 86400);
$appt = $appointments->upsertFromCalendar((int) $user['id'], [
    'google_event_id' => 'evt_abc123',
    'calendar_id' => 'primary',
    'title' => 'Dental Checkup',
    'client_name' => 'Jordan',
    'client_phone' => '+1 (555) 234-5678',
    'start_time' => $startUtc,
    'event_timezone' => 'America/New_York',
    'location' => '123 Main St, Boston, MA',
    'video_link' => 'https://meet.google.com/abc-defg-hij',
    'instructions' => 'Bring your insurance card.',
]);
assert_true($appt['client_phone'] === '+15552345678', 'Client phone sanitized to E.164 digits');
assert_true(str_contains((string) $appt['maps_link'], 'google.com/maps/search'), 'Google Maps link auto-generated');
assert_true(!empty($appt['rsvp_token']), 'RSVP token generated');

// 4. Schedule 2 reminders: 1 due immediately, 1 future (1 hour before)
$rsvpUrl = app_url('r/' . $appt['rsvp_token']);
$rendered = render_sms_template((string) $customTpl['body'], [
    'sender_name' => (string) $user['sender_label'],
    'client_name' => (string) $appt['client_name'],
    'event_title' => (string) $appt['title'],
    'date' => format_event_time((string) $appt['start_time'], (string) $appt['event_timezone'], 'D, M j, Y'),
    'time' => format_event_time((string) $appt['start_time'], (string) $appt['event_timezone'], 'g:i A'),
    'maps_link' => (string) $appt['maps_link'],
    'video_link' => (string) $appt['video_link'],
    'rsvp_link' => $rsvpUrl,
]);
assert_true(str_contains($rendered, '[ApexClinic]'), 'Rendered SMS contains sender label');
assert_true(str_contains($rendered, 'https://meet.google.com/abc-defg-hij'), 'Rendered SMS contains video link');
assert_true(str_contains($rendered, $rsvpUrl), 'Rendered SMS contains RSVP link');

$dueRem = $reminders->create((int) $user['id'], (int) $appt['id'], (int) $customTpl['id'], (string) $appt['client_phone'], $rendered, gmdate('Y-m-d H:i:s', time() - 60), 'Immediate test');
$futureRem = $reminders->create((int) $user['id'], (int) $appt['id'], (int) $customTpl['id'], (string) $appt['client_phone'], $rendered, gmdate('Y-m-d H:i:s', time() + 3600), '1 hour before');
assert_true((int) $dueRem['id'] > 0 && (int) $futureRem['id'] > 0, 'Multiple reminders scheduled for one appointment');

// 5. Pair Android phone & poll due reminders
$paired = $users->pairDevice((string) $user['pairing_code'], 'Pixel 9');
assert_true($paired !== null && str_starts_with((string) $paired['device_token'], 'dev_'), 'Android phone paired and received device token');

$claimed = $reminders->claimDueForUser((int) $user['id'], 10);
assert_true(count($claimed) === 1 && (int) $claimed[0]['id'] === (int) $dueRem['id'], 'Only due reminder claimed by Android phone');

$acked = $reminders->acknowledgeFromDevice((int) $user['id'], (int) $dueRem['id'], 'sent');
assert_true($acked, 'Android phone acknowledged SMS as sent');
$reloadedDue = $reminders->findById((int) $dueRem['id']);
assert_true($reloadedDue !== null && $reloadedDue['status'] === 'sent', 'Reminder status updated to sent');

// 6. Client RSVP Confirm & Cancel
$confirmed = $appointments->recordAttendanceResponse((string) $appt['rsvp_token'], 'confirmed', 'See you then!');
assert_true($confirmed !== null && $confirmed['attendance_status'] === 'confirmed', 'Client confirmed attendance');

$cancelled = $appointments->recordAttendanceResponse((string) $appt['rsvp_token'], 'cancelled', 'Need to reschedule');
assert_true($cancelled !== null && $cancelled['attendance_status'] === 'cancelled', 'Client cancelled appointment');

$reloadedFuture = $reminders->findById((int) $futureRem['id']);
assert_true($reloadedFuture !== null && $reloadedFuture['status'] === 'cancelled', 'Unsent future reminder auto-cancelled when client cancelled');

// Cleanup test SQLite DB
Database::resetForTesting();
if (is_file($testDbPath)) {
    @unlink($testDbPath);
}

echo "\nALL SMOKE TESTS PASSED.\n";
