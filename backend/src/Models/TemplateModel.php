<?php

declare(strict_types=1);

namespace IRemind\Models;

use PDO;

final class TemplateModel
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listByUser(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM templates WHERE user_id = :user_id ORDER BY is_default DESC, id ASC'
        );
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findForUser(int $userId, int $templateId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM templates WHERE id = :id AND user_id = :user_id LIMIT 1'
        );
        $stmt->execute([':id' => $templateId, ':user_id' => $userId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function create(int $userId, string $name, string $body, bool $isDefault = false): array
    {
        if ($isDefault) {
            $reset = $this->db->prepare('UPDATE templates SET is_default = 0 WHERE user_id = :user_id');
            $reset->execute([':user_id' => $userId]);
        }

        $now = utc_now();
        $stmt = $this->db->prepare(
            'INSERT INTO templates (user_id, name, body, is_default, created_at, updated_at)
             VALUES (:user_id, :name, :body, :is_default, :created_at, :updated_at)'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':name' => trim($name),
            ':body' => trim($body),
            ':is_default' => $isDefault ? 1 : 0,
            ':created_at' => $now,
            ':updated_at' => $now,
        ]);

        return (array) $this->findForUser($userId, (int) $this->db->lastInsertId());
    }

    public function deleteForUser(int $userId, int $templateId): bool
    {
        $stmt = $this->db->prepare('DELETE FROM templates WHERE id = :id AND user_id = :user_id');
        $stmt->execute([':id' => $templateId, ':user_id' => $userId]);
        return $stmt->rowCount() > 0;
    }

    public function seedDefaultsForUser(int $userId): void
    {
        $existing = $this->listByUser($userId);
        if ($existing !== []) {
            return;
        }

        $defaults = [
            [
                'name' => 'Standard Appointment Reminder',
                'body' => "[{{sender_name}}] Hi {{client_name}}, reminder for \"{{event_title}}\" on {{date}} at {{time}}.\nLocation: {{location}}\nDirections: {{maps_link}}\nConfirm or cancel: {{rsvp_link}}",
                'is_default' => true,
            ],
            [
                'name' => '1-Hour Quick Reminder',
                'body' => "[{{sender_name}}] See you soon! \"{{event_title}}\" starts at {{time}} today. {{instructions}} Confirm/Cancel: {{rsvp_link}}",
                'is_default' => false,
            ],
            [
                'name' => 'Online Video Meeting',
                'body' => "[{{sender_name}}] Hi {{client_name}}, your video appointment \"{{event_title}}\" is on {{date}} at {{time}}.\nJoin link: {{video_link}}\nConfirm or cancel: {{rsvp_link}}",
                'is_default' => false,
            ],
        ];

        foreach ($defaults as $tpl) {
            $this->create($userId, $tpl['name'], $tpl['body'], $tpl['is_default']);
        }
    }
}
