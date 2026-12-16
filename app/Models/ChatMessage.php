<?php
declare(strict_types=1);

final class ChatMessage
{
    public function __construct(private PDO $db) {}

    public function createPendingUser(int $conversationId, string $content): int
    {
        $query = $this->db->prepare('INSERT INTO chat_messages (conversation_id, role, content, status, created_at)
            VALUES (?, \'user\', ?, \'pending\', UTC_TIMESTAMP())');
        $query->execute([$conversationId, $content]);
        return (int) $this->db->lastInsertId();
    }

    public function completeUser(int $messageId): void
    {
        $query = $this->db->prepare('UPDATE chat_messages SET status = \'complete\' WHERE id = ? AND role = \'user\' AND status = \'pending\'');
        $query->execute([$messageId]);
    }

    public function failUser(int $messageId): void
    {
        $query = $this->db->prepare('UPDATE chat_messages SET status = \'failed\' WHERE id = ? AND role = \'user\' AND status = \'pending\'');
        $query->execute([$messageId]);
    }

    public function createAssistant(int $conversationId, string $content, ?int $inputTokens, ?int $outputTokens): int
    {
        $query = $this->db->prepare('INSERT INTO chat_messages
            (conversation_id, role, content, status, input_tokens, output_tokens, created_at)
            VALUES (?, \'assistant\', ?, \'complete\', ?, ?, UTC_TIMESTAMP())');
        $query->execute([$conversationId, $content, $inputTokens, $outputTokens]);
        return (int) $this->db->lastInsertId();
    }

    public function recentComplete(int $conversationId, int $limit): array
    {
        $limit = max(1, min(41, $limit));
        $query = $this->db->prepare('SELECT role, content FROM chat_messages
            WHERE conversation_id = ? AND status = \'complete\' ORDER BY id DESC LIMIT ' . $limit);
        $query->execute([$conversationId]);
        return array_reverse($query->fetchAll());
    }

    public function listForConversation(int $conversationId, int $limit = 100): array
    {
        $limit = max(1, min(200, $limit));
        $query = $this->db->prepare('SELECT role, content, status, created_at
            FROM chat_messages WHERE conversation_id = ? ORDER BY id DESC LIMIT ' . $limit);
        $query->execute([$conversationId]);
        return array_reverse($query->fetchAll());
    }
}
