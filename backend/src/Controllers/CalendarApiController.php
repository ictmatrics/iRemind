<?php

declare(strict_types=1);

namespace IRemind\Controllers;

use DateTimeImmutable;
use DateTimeZone;
use IRemind\Models\AppointmentModel;
use IRemind\Models\ReminderModel;
use IRemind\Models\TemplateModel;
use IRemind\Models\UserModel;
use IRemind\Security\Auth;
use Throwable;

final class CalendarApiController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly UserModel $users,
        private readonly TemplateModel $templates,
        private readonly AppointmentModel $appointments,
        private readonly ReminderModel $reminders
    ) {
    }

    public function me(): void
    {
        $user = $this->requireUser();
        if ($user === null) {
            return;
        }

        $templates = $this->templates->listByUser((int) $user['id']);
        json_response([
            'ok' => true,
            'user' => $this->publicUser($user),
            'templates' => $templates,
        ]);
    }

    public function updateProfile(): void
    {
        $user = $this->requireUser();
        if ($user === null) {
            return;
        }

        $body = read_json_body();
        $businessName = (string) ($body['business_name'] ?? $user['business_name']);
        $senderLabel = (string) ($body['sender_label'] ?? $user['sender_label']);
        $timezone = (string) ($body['timezone'] ?? $user['timezone']);

        $updated = $this->users->updateProfile((int) $user['id'], $businessName, $senderLabel, $timezone);
        json_response([
            'ok' => true,
            'user' => $this->publicUser($updated),
        ]);
    }

    public function generatePairingCode(): void
    {
        $user = $this->requireUser();
        if ($user === null) {
            return;
        }

        $code = $this->users->generatePairingCode((int) $user['id'], 30);
        json_response([
            'ok' => true,
            'pairing_code' => $code,
            'expires_in_minutes' => 30,
        ]);
    }

    public function listTemplates(): void
    {
        $user = $this->requireUser();
        if ($user === null) {
            return;
        }

        json_response([
            'ok' => true,
            'templates' => $this->templates->listByUser((int) $user['id']),
        ]);
    }

    public function createTemplate(): void
    {
        $user = $this->requireUser();
        if ($user === null) {
            return;
        }

        $body = read_json_body();
        $name = trim((string) ($body['name'] ?? ''));
        $tplBody = trim((string) ($body['body'] ?? ''));
        $isDefault = (bool) ($body['is_default'] ?? false);

        if ($name === '' || $tplBody === '') {
            json_response(['ok' => false, 'error' => 'Template name and body are required.'], 422);
            return;
        }

        $created = $this->templates->create((int) $user['id'], $name, $tplBody, $isDefault);
        json_response(['ok' => true, 'template' => $created], 201);
    }

    public function deleteTemplate(int $templateId): void
    {
        $user = $this->requireUser();
        if ($user === null) {
            return;
        }

        $deleted = $this->templates->deleteForUser((int) $user['id'], $templateId);
        if (!$deleted) {
            json_response(['ok' => false, 'error' => 'Template not found.'], 404);
            return;
        }

        json_response(['ok' => true]);
    }

    public function getEvent(string $googleEventId): void
    {
        $user = $this->requireUser();
        if ($user === null) {
            return;
        }

        $appointment = $this->appointments->findByGoogleEvent((int) $user['id'], $googleEventId);
        if ($appointment === null) {
            json_response([
                'ok' => true,
                'appointment' => null,
                'reminders' => [],
                'rsvp_url' => null,
            ]);
            return;
        }

        $reminders = $this->reminders->listByAppointment((int) $user['id'], (int) $appointment['id']);
        json_response([
            'ok' => true,
            'appointment' => $appointment,
            'reminders' => $reminders,
            'rsvp_url' => app_url('r/' . $appointment['rsvp_token']),
        ]);
    }

    public function markEventSynced(string $googleEventId): void
    {
        $user = $this->requireUser();
        if ($user === null) {
            return;
        }

        $this->appointments->markCalendarSynced((int) $user['id'], $googleEventId);
        json_response(['ok' => true]);
    }

    /**
     * Upserts the Calendar event and schedules one or more SMS reminders.
     */
    public function scheduleReminders(): void
    {
        $user = $this->requireUser();
        if ($user === null) {
            return;
        }

        $body = read_json_body();
        $event = is_array($body['event'] ?? null) ? $body['event'] : [];
        $schedules = is_array($body['schedules'] ?? null) ? $body['schedules'] : [];

        $googleEventId = trim((string) ($event['google_event_id'] ?? ''));
        $clientPhone = sanitize_phone((string) ($event['client_phone'] ?? ''));
        $startTimeRaw = trim((string) ($event['start_time'] ?? ''));

        if ($googleEventId === '' || $startTimeRaw === '') {
            json_response(['ok' => false, 'error' => 'google_event_id and start_time are required.'], 422);
            return;
        }

        if ($clientPhone === '' || strlen(preg_replace('/\D+/', '', $clientPhone) ?? '') < 7) {
            json_response(['ok' => false, 'error' => 'A valid client phone number is required.'], 422);
            return;
        }

        if ($schedules === []) {
            json_response(['ok' => false, 'error' => 'At least one reminder schedule is required.'], 422);
            return;
        }

        try {
            $appointment = $this->appointments->upsertFromCalendar((int) $user['id'], $event);
        } catch (Throwable $e) {
            json_response(['ok' => false, 'error' => 'Invalid event data: ' . $e->getMessage()], 422);
            return;
        }

        $templateId = isset($body['template_id']) && is_numeric($body['template_id'])
            ? (int) $body['template_id']
            : null;
        $customMessage = trim((string) ($body['custom_message'] ?? ''));
        $senderLabel = trim((string) ($body['sender_label'] ?? $user['sender_label']));
        if ($senderLabel === '') {
            $senderLabel = (string) $user['sender_label'];
        }

        $messageTemplate = $customMessage;
        if ($messageTemplate === '' && $templateId !== null) {
            $tpl = $this->templates->findForUser((int) $user['id'], $templateId);
            if ($tpl !== null) {
                $messageTemplate = (string) $tpl['body'];
            }
        }
        if ($messageTemplate === '') {
            $messageTemplate = "[{{sender_name}}] Reminder: \"{{event_title}}\" on {{date}} at {{time}}. Confirm or cancel: {{rsvp_link}}";
        }

        $eventTz = (string) ($appointment['event_timezone'] ?: $user['timezone'] ?: 'UTC');
        $rsvpUrl = app_url('r/' . $appointment['rsvp_token']);
        $vars = [
            'sender_name' => $senderLabel,
            'business_name' => (string) $user['business_name'],
            'client_name' => (string) ($appointment['client_name'] ?: 'there'),
            'event_title' => (string) $appointment['title'],
            'date' => format_event_time((string) $appointment['start_time'], $eventTz, 'D, M j, Y'),
            'time' => format_event_time((string) $appointment['start_time'], $eventTz, 'g:i A'),
            'location' => (string) ($appointment['location'] ?? ''),
            'maps_link' => (string) ($appointment['maps_link'] ?? ''),
            'video_link' => (string) ($appointment['video_link'] ?? ''),
            'instructions' => (string) ($appointment['instructions'] ?? ''),
            'rsvp_link' => $rsvpUrl,
        ];

        $renderedMessage = render_sms_template($messageTemplate, $vars);
        $startDt = new DateTimeImmutable((string) $appointment['start_time'], new DateTimeZone('UTC'));

        $createdReminders = [];
        foreach ($schedules as $item) {
            if (!is_array($item)) {
                continue;
            }

            $sendAtUtc = null;
            $offsetLabel = null;

            if (!empty($item['send_at'])) {
                try {
                    $sendAtUtc = normalize_datetime((string) $item['send_at']);
                    $offsetLabel = trim((string) ($item['label'] ?? 'Custom time'));
                } catch (Throwable) {
                    continue;
                }
            } elseif (isset($item['offset_minutes']) && is_numeric($item['offset_minutes'])) {
                $minutes = max(0, (int) $item['offset_minutes']);
                $sendAtUtc = $startDt->modify('-' . $minutes . ' minutes')->format('Y-m-d H:i:s');
                $offsetLabel = trim((string) ($item['label'] ?? $this->formatOffsetLabel($minutes)));
            }

            if ($sendAtUtc === null) {
                continue;
            }

            $perItemBody = !empty($item['custom_message'])
                ? render_sms_template((string) $item['custom_message'], $vars)
                : $renderedMessage;

            $createdReminders[] = $this->reminders->create(
                (int) $user['id'],
                (int) $appointment['id'],
                $templateId,
                (string) $appointment['client_phone'],
                $perItemBody,
                $sendAtUtc,
                $offsetLabel
            );
        }

        if ($createdReminders === []) {
            json_response(['ok' => false, 'error' => 'No valid reminder schedules were provided.'], 422);
            return;
        }

        json_response([
            'ok' => true,
            'appointment' => $appointment,
            'rsvp_url' => $rsvpUrl,
            'created_reminders' => $createdReminders,
            'all_reminders' => $this->reminders->listByAppointment((int) $user['id'], (int) $appointment['id']),
        ], 201);
    }

    public function cancelReminder(int $reminderId): void
    {
        $user = $this->requireUser();
        if ($user === null) {
            return;
        }

        $cancelled = $this->reminders->cancelForUser((int) $user['id'], $reminderId);
        if (!$cancelled) {
            json_response(['ok' => false, 'error' => 'Scheduled reminder not found or already sent.'], 404);
            return;
        }

        json_response(['ok' => true]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function requireUser(): ?array
    {
        $user = $this->auth->authenticateApiKey();
        if ($user === null) {
            json_response(['ok' => false, 'error' => 'Unauthorized. Provide a valid Bearer API key.'], 401);
            return null;
        }
        return $user;
    }

    /**
     * @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    private function publicUser(array $user): array
    {
        $deviceOnline = false;
        if (!empty($user['device_last_seen_at'])) {
            $lastSeen = strtotime((string) $user['device_last_seen_at'] . ' UTC');
            if ($lastSeen !== false && (time() - $lastSeen) <= 180) {
                $deviceOnline = true;
            }
        }

        return [
            'id' => (int) $user['id'],
            'email' => $user['email'],
            'business_name' => $user['business_name'],
            'sender_label' => $user['sender_label'],
            'timezone' => $user['timezone'],
            'device_paired' => !empty($user['device_token']),
            'device_name' => $user['device_name'],
            'device_last_seen_at' => $user['device_last_seen_at'],
            'device_online' => $deviceOnline,
        ];
    }

    private function formatOffsetLabel(int $minutes): string
    {
        if ($minutes === 0) {
            return 'At event start';
        }
        if ($minutes % 1440 === 0) {
            $days = intdiv($minutes, 1440);
            return $days . ($days === 1 ? ' day before' : ' days before');
        }
        if ($minutes % 60 === 0) {
            $hours = intdiv($minutes, 60);
            return $hours . ($hours === 1 ? ' hour before' : ' hours before');
        }
        return $minutes . ' min before';
    }
}
