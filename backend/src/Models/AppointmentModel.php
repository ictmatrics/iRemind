<?php

declare(strict_types=1);

namespace IRemind\Models;

use PDO;

final class AppointmentModel
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM appointments WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByGoogleEvent(int $userId, string $googleEventId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM appointments WHERE user_id = :user_id AND google_event_id = :event_id LIMIT 1'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':event_id' => $googleEventId,
        ]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByRsvpToken(string $token): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT a.*, u.business_name, u.sender_label
             FROM appointments a
             INNER JOIN users u ON u.id = a.user_id
             WHERE a.rsvp_token = :token
             LIMIT 1'
        );
        $stmt->execute([':token' => $token]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function upsertFromCalendar(int $userId, array $data): array
    {
        $googleEventId = trim((string) ($data['google_event_id'] ?? ''));
        $existing = $this->findByGoogleEvent($userId, $googleEventId);
        $now = utc_now();

        $location = trim((string) ($data['location'] ?? ''));
        $mapsLink = trim((string) ($data['maps_link'] ?? ''));
        if ($mapsLink === '' && $location !== '') {
            $mapsLink = (string) build_maps_url($location);
        }

        $fields = [
            ':calendar_id' => trim((string) ($data['calendar_id'] ?? 'primary')) ?: 'primary',
            ':title' => trim((string) ($data['title'] ?? 'Appointment')) ?: 'Appointment',
            ':client_name' => trim((string) ($data['client_name'] ?? '')) ?: null,
            ':client_phone' => sanitize_phone((string) ($data['client_phone'] ?? '')),
            ':client_email' => trim((string) ($data['client_email'] ?? '')) ?: null,
            ':start_time' => normalize_datetime((string) $data['start_time']),
            ':end_time' => !empty($data['end_time']) ? normalize_datetime((string) $data['end_time']) : null,
            ':event_timezone' => trim((string) ($data['event_timezone'] ?? 'UTC')) ?: 'UTC',
            ':location' => $location !== '' ? $location : null,
            ':maps_link' => $mapsLink !== '' ? $mapsLink : null,
            ':video_link' => trim((string) ($data['video_link'] ?? '')) ?: null,
            ':instructions' => trim((string) ($data['instructions'] ?? '')) ?: null,
            ':updated_at' => $now,
        ];

        if ($existing !== null) {
            $stmt = $this->db->prepare(
                'UPDATE appointments
                 SET calendar_id = :calendar_id,
                     title = :title,
                     client_name = :client_name,
                     client_phone = :client_phone,
                     client_email = :client_email,
                     start_time = :start_time,
                     end_time = :end_time,
                     event_timezone = :event_timezone,
                     location = :location,
                     maps_link = :maps_link,
                     video_link = :video_link,
                     instructions = :instructions,
                     updated_at = :updated_at
                 WHERE id = :id'
            );
            $fields[':id'] = (int) $existing['id'];
            $stmt->execute($fields);
            return (array) $this->findById((int) $existing['id']);
        }

        $rsvpToken = random_token(12);
        $stmt = $this->db->prepare(
            'INSERT INTO appointments (
                user_id, google_event_id, calendar_id, title, client_name, client_phone, client_email,
                start_time, end_time, event_timezone, location, maps_link, video_link, instructions,
                rsvp_token, attendance_status, calendar_synced, created_at, updated_at
             ) VALUES (
                :user_id, :google_event_id, :calendar_id, :title, :client_name, :client_phone, :client_email,
                :start_time, :end_time, :event_timezone, :location, :maps_link, :video_link, :instructions,
                :rsvp_token, :attendance_status, 1, :created_at, :updated_at
             )'
        );
        $fields[':user_id'] = $userId;
        $fields[':google_event_id'] = $googleEventId;
        $fields[':rsvp_token'] = $rsvpToken;
        $fields[':attendance_status'] = 'pending';
        $fields[':created_at'] = $now;
        $stmt->execute($fields);

        return (array) $this->findById((int) $this->db->lastInsertId());
    }

    /**
     * Records a client's Confirm or Cancel response and marks calendar_synced = 0.
     *
     * @return array<string, mixed>|null
     */
    public function recordAttendanceResponse(string $rsvpToken, string $status, ?string $note = null): ?array
    {
        if (!in_array($status, ['confirmed', 'cancelled'], true)) {
            return null;
        }

        $appointment = $this->findByRsvpToken($rsvpToken);
        if ($appointment === null) {
            return null;
        }

        $now = utc_now();
        $stmt = $this->db->prepare(
            'UPDATE appointments
             SET attendance_status = :status,
                 attendance_note = :note,
                 responded_at = :responded_at,
                 calendar_synced = 0,
                 updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->execute([
            ':status' => $status,
            ':note' => trim((string) $note) !== '' ? trim((string) $note) : null,
            ':responded_at' => $now,
            ':updated_at' => $now,
            ':id' => (int) $appointment['id'],
        ]);

        // If client cancelled, automatically cancel any future unsent reminders for this appointment.
        if ($status === 'cancelled') {
            $cancelRem = $this->db->prepare(
                "UPDATE reminders
                 SET status = 'cancelled', updated_at = :now
                 WHERE appointment_id = :appointment_id AND status = 'scheduled'"
            );
            $cancelRem->execute([
                ':now' => $now,
                ':appointment_id' => (int) $appointment['id'],
            ]);
        }

        return $this->findByRsvpToken($rsvpToken);
    }

    public function markCalendarSynced(int $userId, string $googleEventId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE appointments SET calendar_synced = 1, updated_at = :now WHERE user_id = :user_id AND google_event_id = :event_id'
        );
        $stmt->execute([
            ':now' => utc_now(),
            ':user_id' => $userId,
            ':event_id' => $googleEventId,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listRecentByUser(int $userId, int $limit = 20): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM appointments WHERE user_id = :user_id ORDER BY start_time DESC LIMIT :lim'
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
