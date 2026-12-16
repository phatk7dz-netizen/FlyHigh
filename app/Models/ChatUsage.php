<?php
declare(strict_types=1);

final class ChatUsage
{
    public function __construct(private PDO $db) {}

    /** @return array{actor_type:string,actor_key:string,minute_start:string,day_start:string} */
    public function reserve(array $owner, int $perMinuteLimit, int $perDayLimit): array
    {
        $actorType = (string) ($owner['type'] ?? '');
        $actorKey = (string) ($owner['usage_key'] ?? '');
        if (!in_array($actorType, ['guest', 'user'], true) || !preg_match('/\A[a-f0-9]{64}\z/D', $actorKey)) {
            throw new RuntimeException('Invalid chat usage actor.');
        }

        $now = time();
        $minuteStart = gmdate('Y-m-d H:i:00', $now);
        $dayStart = gmdate('Y-m-d 00:00:00', $now);
        $windows = [
            ['type' => 'day', 'start' => $dayStart, 'expires' => gmdate('Y-m-d H:i:s', strtotime($dayStart . ' UTC') + (32 * 86400)), 'limit' => $perDayLimit],
            ['type' => 'minute', 'start' => $minuteStart, 'expires' => gmdate('Y-m-d H:i:s', strtotime($minuteStart . ' UTC') + (2 * 86400)), 'limit' => $perMinuteLimit],
        ];

        $this->db->exec('DELETE FROM chat_usage_windows WHERE expires_at <= UTC_TIMESTAMP() LIMIT 100');
        $this->db->beginTransaction();
        try {
            $insert = $this->db->prepare('INSERT IGNORE INTO chat_usage_windows
                (actor_type, actor_key, window_type, window_start_utc, expires_at)
                VALUES (?, ?, ?, ?, ?)');
            $select = $this->db->prepare('SELECT id, request_count FROM chat_usage_windows
                WHERE actor_type = ? AND actor_key = ? AND window_type = ? AND window_start_utc = ? FOR UPDATE');
            $update = $this->db->prepare('UPDATE chat_usage_windows SET request_count = request_count + 1, updated_at = UTC_TIMESTAMP() WHERE id = ?');
            $selected = [];
            foreach ($windows as $window) {
                $insert->execute([$actorType, $actorKey, $window['type'], $window['start'], $window['expires']]);
                $select->execute([$actorType, $actorKey, $window['type'], $window['start']]);
                $row = $select->fetch();
                if (!$row) throw new RuntimeException('Chat usage window could not be locked.');
                if ((int) $row['request_count'] >= $window['limit']) {
                    throw new ChatQuotaExceeded($window['type']);
                }
                $selected[] = (int) $row['id'];
            }
            foreach ($selected as $id) $update->execute([$id]);
            $this->db->commit();
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }

        return ['actor_type' => $actorType, 'actor_key' => $actorKey, 'minute_start' => $minuteStart, 'day_start' => $dayStart];
    }

    public function recordTokens(array $reservation, ?int $inputTokens, ?int $outputTokens): void
    {
        $query = $this->db->prepare('UPDATE chat_usage_windows
            SET input_tokens = input_tokens + ?, output_tokens = output_tokens + ?, updated_at = UTC_TIMESTAMP()
            WHERE actor_type = ? AND actor_key = ? AND window_type = ? AND window_start_utc = ?');
        foreach ([['day', $reservation['day_start']], ['minute', $reservation['minute_start']]] as [$type, $start]) {
            $query->execute([
                max(0, min(2000000, $inputTokens ?? 0)),
                max(0, min(2000000, $outputTokens ?? 0)),
                $reservation['actor_type'],
                $reservation['actor_key'],
                $type,
                $start,
            ]);
        }
    }
}
