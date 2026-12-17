<?php

declare(strict_types=1);

namespace IRemind\Models;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class UserModel
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE LOWER(email) = LOWER(:email) LIMIT 1');
        $stmt->execute([':email' => trim($email)]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByApiKey(string $apiKey): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE api_key = :api_key LIMIT 1');
        $stmt->execute([':api_key' => $apiKey]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByDeviceToken(string $deviceToken): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE device_token = :device_token LIMIT 1');
        $stmt->execute([':device_token' => $deviceToken]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findFirst(): ?array
    {
        $stmt = $this->db->query('SELECT * FROM users ORDER BY id ASC LIMIT 1');
        $row = $stmt !== false ? $stmt->fetch() : false;
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function create(string $email, string $businessName = 'iRemind', string $senderLabel = 'iRemind', string $timezone = 'UTC'): array
    {
        $now = utc_now();
        $apiKey = 'irm_' . random_token(24);
        $pairingCode = random_pairing_code();
        $expiresAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->modify('+30 minutes')
            ->format('Y-m-d H:i:s');

        $stmt = $this->db->prepare(
            'INSERT INTO users (email, business_name, sender_label, timezone, api_key, pairing_code, pairing_code_expires_at, created_at, updated_at)
             VALUES (:email, :business_name, :sender_label, :timezone, :api_key, :pairing_code, :pairing_code_expires_at, :created_at, :updated_at)'
        );
        $stmt->execute([
            ':email' => trim($email),
            ':business_name' => trim($businessName) !== '' ? trim($businessName) : 'iRemind',
            ':sender_label' => trim($senderLabel) !== '' ? trim($senderLabel) : 'iRemind',
            ':timezone' => trim($timezone) !== '' ? trim($timezone) : 'UTC',
            ':api_key' => $apiKey,
            ':pairing_code' => $pairingCode,
            ':pairing_code_expires_at' => $expiresAt,
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);

        $id = (int) $this->db->lastInsertId();
        $templateModel = new TemplateModel($this->db);
        $templateModel->seedDefaultsForUser($id);

        return (array) $this->findById($id);
    }

    /**
     * @return array<string, mixed>
     */
    public function updateProfile(int $userId, string $businessName, string $senderLabel, string $timezone): array
    {
        $stmt = $this->db->prepare(
            'UPDATE users
             SET business_name = :business_name,
                 sender_label = :sender_label,
                 timezone = :timezone,
                 updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->execute([
            ':business_name' => trim($businessName) !== '' ? trim($businessName) : 'iRemind',
            ':sender_label' => trim($senderLabel) !== '' ? trim($senderLabel) : 'iRemind',
            ':timezone' => trim($timezone) !== '' ? trim($timezone) : 'UTC',
            ':updated_at' => utc_now(),
            ':id' => $userId,
        ]);

        return (array) $this->findById($userId);
    }

    public function generatePairingCode(int $userId, int $validMinutes = 30): string
    {
        $code = random_pairing_code();
        $expiresAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->modify('+' . $validMinutes . ' minutes')
            ->format('Y-m-d H:i:s');

        $stmt = $this->db->prepare(
            'UPDATE users
             SET pairing_code = :code,
                 pairing_code_expires_at = :expires_at,
                 updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->execute([
            ':code' => $code,
            ':expires_at' => $expiresAt,
            ':updated_at' => utc_now(),
            ':id' => $userId,
        ]);

        return $code;
    }

    /**
     * Pairs an Android phone using a valid pairing code and issues a device_token.
     *
     * @return array<string, mixed>|null
     */
    public function pairDevice(string $pairingCode, string $deviceName): ?array
    {
        $normalized = strtoupper(trim($pairingCode));
        $stmt = $this->db->prepare(
            'SELECT * FROM users WHERE pairing_code = :code AND pairing_code_expires_at >= :now LIMIT 1'
        );
        $stmt->execute([
            ':code' => $normalized,
            ':now' => utc_now(),
        ]);
        $user = $stmt->fetch();
        if (!is_array($user)) {
            return null;
        }

        $deviceToken = 'dev_' . random_token(24);
        $now = utc_now();

        $update = $this->db->prepare(
            'UPDATE users
             SET device_token = :device_token,
                 device_name = :device_name,
                 device_last_seen_at = :last_seen,
                 pairing_code = NULL,
                 pairing_code_expires_at = NULL,
                 updated_at = :updated_at
             WHERE id = :id'
        );
        $update->execute([
            ':device_token' => $deviceToken,
            ':device_name' => trim($deviceName) !== '' ? trim($deviceName) : 'Android Phone',
            ':last_seen' => $now,
            ':updated_at' => $now,
            ':id' => (int) $user['id'],
        ]);

        return $this->findById((int) $user['id']);
    }

    public function touchDeviceHeartbeat(int $userId, ?string $deviceName = null): void
    {
        if ($deviceName !== null && trim($deviceName) !== '') {
            $stmt = $this->db->prepare(
                'UPDATE users SET device_last_seen_at = :now, device_name = :name, updated_at = :now WHERE id = :id'
            );
            $stmt->execute([
                ':now' => utc_now(),
                ':name' => trim($deviceName),
                ':id' => $userId,
            ]);
            return;
        }

        $stmt = $this->db->prepare(
            'UPDATE users SET device_last_seen_at = :now, updated_at = :now WHERE id = :id'
        );
        $stmt->execute([
            ':now' => utc_now(),
            ':id' => $userId,
        ]);
    }
}
