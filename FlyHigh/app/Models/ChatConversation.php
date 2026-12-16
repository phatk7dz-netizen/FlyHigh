<?php
declare(strict_types=1);

final class ChatConversation
{
    public function __construct(private PDO $db) {}

    public function create(array $owner, int $historyDays): array
    {
        if (($owner['type'] ?? '') !== 'user'
            || !filter_var($owner['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
            throw new RuntimeException('Only authenticated customers can persist chat conversations.');
        }
        $this->purgeExpired();
        $ownerWhere = $this->ownerWhere($owner);
        $count = $this->db->prepare('SELECT COUNT(*) FROM chat_conversations WHERE ' . $ownerWhere['sql'] . ' AND expires_at > UTC_TIMESTAMP()');
        $count->execute($ownerWhere['params']);
        if ((int) $count->fetchColumn() >= 30) {
            throw new ChatQuotaExceeded('conversation_limit');
        }

        $publicId = bin2hex(random_bytes(16));
        $expiresAt = gmdate('Y-m-d H:i:s', time() + ($historyDays * 86400));
        $query = $this->db->prepare('INSERT INTO chat_conversations
            (public_id, user_id, guest_token_hash, title, created_at, updated_at, expires_at)
            VALUES (?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP(), ?)');
        $query->execute([
            $publicId,
            (int) $owner['user_id'],
            null,
            'Cuộc trò chuyện mới',
            $expiresAt,
        ]);
        return ['id' => $publicId, 'title' => 'Cuộc trò chuyện mới', 'created_at' => gmdate(DATE_ATOM), 'updated_at' => gmdate(DATE_ATOM)];
    }

    public function listOwned(array $owner, int $limit = 30): array
    {
        $this->purgeExpired();
        $ownerWhere = $this->ownerWhere($owner);
        $query = $this->db->prepare('SELECT public_id AS id, title, created_at, updated_at
            FROM chat_conversations WHERE ' . $ownerWhere['sql'] . ' AND expires_at > UTC_TIMESTAMP()
            ORDER BY updated_at DESC, id DESC LIMIT ' . max(1, min(50, $limit)));
        $query->execute($ownerWhere['params']);
        return $query->fetchAll();
    }

    public function findOwned(string $publicId, array $owner): ?array
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/D', $publicId)) return null;
        $ownerWhere = $this->ownerWhere($owner);
        $query = $this->db->prepare('SELECT id, public_id, title, expires_at FROM chat_conversations
            WHERE public_id = ? AND ' . $ownerWhere['sql'] . ' AND expires_at > UTC_TIMESTAMP() LIMIT 1');
        $query->execute([$publicId, ...$ownerWhere['params']]);
        return $query->fetch() ?: null;
    }

    public function deleteOwned(string $publicId, array $owner): bool
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/D', $publicId)) return false;
        $ownerWhere = $this->ownerWhere($owner);
        $query = $this->db->prepare('DELETE FROM chat_conversations WHERE public_id = ? AND ' . $ownerWhere['sql']);
        $query->execute([$publicId, ...$ownerWhere['params']]);
        return $query->rowCount() === 1;
    }

    public function touch(int $id): void
    {
        $query = $this->db->prepare('UPDATE chat_conversations SET updated_at = UTC_TIMESTAMP() WHERE id = ?');
        $query->execute([$id]);
    }

    public function setInitialTitle(int $id, string $title): void
    {
        $title = trim(preg_replace('/\s+/u', ' ', $title) ?? '');
        $title = mb_substr($title, 0, 110, 'UTF-8');
        if ($title === '') return;
        $query = $this->db->prepare('UPDATE chat_conversations SET title = ?, updated_at = UTC_TIMESTAMP()
            WHERE id = ? AND title = ?');
        $query->execute([$title, $id, 'Cuộc trò chuyện mới']);
    }

    private function purgeExpired(): void
    {
        $this->db->exec('DELETE FROM chat_conversations WHERE expires_at <= UTC_TIMESTAMP() LIMIT 100');
    }

    private function ownerWhere(array $owner): array
    {
        if (($owner['type'] ?? '') === 'user' && filter_var($owner['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
            return ['sql' => 'user_id = ? AND guest_token_hash IS NULL', 'params' => [(int) $owner['user_id']]];
        }
        throw new RuntimeException('Invalid chat owner.');
    }
}
