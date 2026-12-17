<?php

declare(strict_types=1);

namespace IRemind\Models;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class ReminderModel
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listByAppointment(int $userId, int $appointmentId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM reminders
             WHERE user_id = :user_id AND appointment_id = :appointment_id
             ORDER BY send_at ASC, id ASC'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':appointment_id' => $appointmentId,
        ]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listRecentByUser(int $userId, int $limit = 30): array
    {
        $stmt = $this->db->prepare(
            'SELECT r.*, a.title AS appointment_title, a.attendance_status
             FROM reminders r
             INNER JOIN appointments a ON a.id = r.appointment_id
             WHERE r.user_id = :user_id
             ORDER BY r.send_at DESC
             LIMIT :lim'
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>
     */
    public function create(
        int $userId,
        int $appointmentId,
        ?int $templateId,
        string $recipientPhone,
        string $messageBody,
        string $sendAtUtc,
        ?string $offsetLabel = null
    ): array {
        $now = utc_now();
        $stmt = $this->db->prepare(
            'INSERT INTO reminders (
                user_id, appointment_id, template_id, recipient_phone, message_body,
                send_at, offset_label, status, attempts, created_at, updated_at
             ) VALUES (
                :user_id, :appointment_id, :template_id, :recipient_phone, :message_body,
                :send_at, :offset_label, :status, 0, :created_at, :updated_at
             )'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':appointment_id' => $appointmentId,
            ':template_id' => $templateId,
            ':recipient_phone' => sanitize_phone($recipientPhone),
            ':message_body' => trim($messageBody),
            ':send_at' => normalize_datetime($sendAtUtc),
            ':offset_label' => $offsetLabel !== null && trim($offsetLabel) !== '' ? trim($offsetLabel) : null,
            ':status' => 'scheduled',
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);

        $id = (int) $this->db->lastInsertId();
        return (array) $this->findById($id);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM reminders WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function cancelForUser(int $userId, int $reminderId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE reminders
             SET status = 'cancelled', updated_at = :now
             WHERE id = :id AND user_id = :user_id AND status IN ('scheduled', 'queued')"
        );
        $stmt->execute([
            ':now' => utc_now(),
            ':id' => $reminderId,
            ':user_id' => $userId,
        ]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Atomically claims due reminders for the user's paired Android phone to send.
     * Also re-claims stale 'queued' items older than 5 minutes in case the phone lost connectivity.
     *
     * @return array<int, array<string, mixed>>
     */
    public function claimDueForUser(int $userId, int $limit = 10): array
    {
        $now = utc_now();
        $staleCutoff = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->modify('-5 minutes')
            ->format('Y-m-d H:i:s');

        $this->db->beginTransaction();
        try {
            $select = $this->db->prepare(
                "SELECT id, recipient_phone, message_body, send_at, appointment_id, attempts
                 FROM reminders
                 WHERE user_id = :user_id
                   AND (
                       (status = 'scheduled' AND send_at <= :now)
                       OR (status = 'queued' AND claimed_at IS NOT NULL AND claimed_at <= :stale_cutoff AND attempts < 3)
                   )
                 ORDER BY send_at ASC
                 LIMIT :lim"
            );
            $select->bindValue(':user_id', $userId, PDO::PARAM_INT);
            $select->bindValue(':now', $now);
            $select->bindValue(':stale_cutoff', $staleCutoff);
            $select->bindValue(':lim', $limit, PDO::PARAM_INT);
            $select->execute();
            $rows = $select->fetchAll();

            if ($rows === []) {
                $this->db->commit();
                return [];
            }

            $update = $this->db->prepare(
                "UPDATE reminders
                 SET status = 'queued',
                     attempts = attempts + 1,
                     claimed_at = :now,
                     updated_at = :now
                 WHERE id = :id"
            );
            foreach ($rows as $row) {
                $update->execute([
                    ':now' => $now,
                    ':id' => (int) $row['id'],
                ]);
            }

            $this->db->commit();
            return $rows;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function acknowledgeFromDevice(int $userId, int $reminderId, string $status, ?string $error = null): bool
    {
        if (!in_array($status, ['sent', 'failed'], true)) {
            return false;
        }

        $now = utc_now();
        $stmt = $this->db->prepare(
            'UPDATE reminders
             SET status = :status,
                 sent_at = :sent_at,
                 last_error = :last_error,
                 updated_at = :updated_at
             WHERE id = :id AND user_id = :user_id'
        );
        $stmt->execute([
            ':status' => $status,
            ':sent_at' => $status === 'sent' ? $now : null,
            ':last_error' => $status === 'failed' ? trim((string) $error) : null,
            ':updated_at' => $now,
            ':id' => $reminderId,
            ':user_id' => $userId,
        ]);

        return $stmt->rowCount() > 0;
    }
}
