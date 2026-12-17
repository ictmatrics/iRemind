<?php

declare(strict_types=1);

namespace IRemind\Controllers;

use IRemind\Models\ReminderModel;
use IRemind\Models\UserModel;
use IRemind\Security\Auth;

final class DeviceApiController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly UserModel $users,
        private readonly ReminderModel $reminders
    ) {
    }

    /**
     * POST /api/device/pair
     * Exchanges a short-lived pairing code for a persistent device_token.
     */
    public function pair(): void
    {
        $body = read_json_body();
        $code = trim((string) ($body['pairing_code'] ?? ''));
        $deviceName = trim((string) ($body['device_name'] ?? 'Android Phone'));

        if ($code === '') {
            json_response(['ok' => false, 'error' => 'Pairing code is required.'], 422);
            return;
        }

        $user = $this->users->pairDevice($code, $deviceName);
        if ($user === null) {
            json_response(['ok' => false, 'error' => 'Invalid or expired pairing code.'], 401);
            return;
        }

        json_response([
            'ok' => true,
            'device_token' => $user['device_token'],
            'business_name' => $user['business_name'],
            'email' => $user['email'],
            'poll_interval_seconds' => 30,
        ]);
    }

    /**
     * POST /api/device/heartbeat
     */
    public function heartbeat(): void
    {
        $user = $this->requireDevice();
        if ($user === null) {
            return;
        }

        $body = read_json_body();
        $deviceName = isset($body['device_name']) ? (string) $body['device_name'] : null;
        $this->users->touchDeviceHeartbeat((int) $user['id'], $deviceName);

        json_response([
            'ok' => true,
            'server_time_utc' => utc_now(),
        ]);
    }

    /**
     * GET /api/device/poll
     * Returns due SMS reminders and marks them as queued for this phone.
     */
    public function poll(): void
    {
        $user = $this->requireDevice();
        if ($user === null) {
            return;
        }

        $this->users->touchDeviceHeartbeat((int) $user['id']);
        $limit = isset($_GET['limit']) && is_numeric($_GET['limit'])
            ? max(1, min(25, (int) $_GET['limit']))
            : 10;

        $due = $this->reminders->claimDueForUser((int) $user['id'], $limit);
        json_response([
            'ok' => true,
            'server_time_utc' => utc_now(),
            'messages' => $due,
        ]);
    }

    /**
     * POST /api/device/ack
     * Reports whether an SMS was sent or failed on the Android device.
     */
    public function ack(): void
    {
        $user = $this->requireDevice();
        if ($user === null) {
            return;
        }

        $body = read_json_body();
        $reminderId = isset($body['reminder_id']) && is_numeric($body['reminder_id'])
            ? (int) $body['reminder_id']
            : 0;
        $status = strtolower(trim((string) ($body['status'] ?? '')));
        $error = isset($body['error']) ? (string) $body['error'] : null;

        if ($reminderId <= 0 || !in_array($status, ['sent', 'failed'], true)) {
            json_response(['ok' => false, 'error' => 'Valid reminder_id and status (sent|failed) are required.'], 422);
            return;
        }

        $updated = $this->reminders->acknowledgeFromDevice((int) $user['id'], $reminderId, $status, $error);
        if (!$updated) {
            json_response(['ok' => false, 'error' => 'Reminder not found for this device.'], 404);
            return;
        }

        json_response(['ok' => true]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function requireDevice(): ?array
    {
        $user = $this->auth->authenticateDevice();
        if ($user === null) {
            json_response(['ok' => false, 'error' => 'Unauthorized device token. Please pair again.'], 401);
            return null;
        }
        return $user;
    }
}
