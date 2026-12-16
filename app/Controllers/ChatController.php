<?php
declare(strict_types=1);

require_once __DIR__ . '/../Services/ChatExceptions.php';
require_once __DIR__ . '/../Services/ChatConfig.php';
require_once __DIR__ . '/../Models/ChatConversation.php';
require_once __DIR__ . '/../Models/ChatMessage.php';
require_once __DIR__ . '/../Models/ChatUsage.php';
require_once __DIR__ . '/../Services/ChatPrivacyService.php';
require_once __DIR__ . '/../Services/ChatContextService.php';
require_once __DIR__ . '/../Services/OpenAIResponsesService.php';
require_once __DIR__ . '/../Services/GeminiInteractionsService.php';
require_once __DIR__ . '/../Services/ChatFaqFallbackService.php';
require_once __DIR__ . '/../Services/ChatAssistantService.php';

function chat_controller_dispatch(string $action, string ...$arguments): void
{
    (new ChatController())->{$action}(...$arguments);
}

final class ChatController
{
    private ?ChatAssistantService $assistant = null;
    private ?ChatConfig $config = null;

    public function conversations(): void
    {
        $this->guarded(function (): void {
            $owner = $this->owner();
            $this->respond(['ok' => true, 'conversations' => $this->assistant()->listConversations($owner)]);
        });
    }

    public function createConversation(): void
    {
        $this->guarded(function (): void {
            $this->requireCsrf();
            $owner = $this->owner();
            $conversation = $this->assistant()->createConversation($owner);
            if ($owner['type'] === 'guest') $this->rememberGuestConversation($conversation['id']);
            $this->respond(['ok' => true, 'conversation' => $conversation], 201);
        });
    }

    public function messages(string $id): void
    {
        $this->guarded(function () use ($id): void {
            $owner = $this->owner();
            $messages = $this->assistant()->getMessages($id, $owner);
            if ($messages === null) $this->error(404, 'conversation_not_found', 'Không tìm thấy cuộc trò chuyện này.');
            $this->respond(['ok' => true, 'messages' => $messages]);
        });
    }

    public function deleteConversation(string $id): void
    {
        $this->guarded(function () use ($id): void {
            $this->requireCsrf();
            $owner = $this->owner();
            $deleted = $owner['type'] === 'guest'
                ? $this->forgetGuestConversation($id)
                : $this->assistant()->deleteConversation($id, $owner);
            if (!$deleted) {
                $this->error(404, 'conversation_not_found', 'Không tìm thấy cuộc trò chuyện này.');
            }
            $this->respond(['ok' => true]);
        });
    }

    public function sendMessage(): void
    {
        $this->guarded(function (): void {
            $body = $this->readJsonBody();
            $this->requireCsrf();
            $conversationId = $body['conversation_id'] ?? null;
            $message = $body['message'] ?? null;
            if (!is_string($conversationId) || !preg_match('/\A[a-f0-9]{32}\z/D', $conversationId)) {
                $this->error(422, 'invalid_conversation', 'Hãy bắt đầu một cuộc trò chuyện mới rồi thử lại.');
            }
            if (!is_string($message) || trim($message) === '') {
                $this->error(422, 'empty_message', 'Bạn hãy nhập nội dung trước khi gửi.');
            }
            $message = trim($message);
            if (mb_strlen($message, 'UTF-8') > $this->config()->maxMessageChars()) {
                $this->error(422, 'message_too_long', 'Tin nhắn tối đa ' . $this->config()->maxMessageChars() . ' ký tự.');
            }

            $owner = $this->owner();
            $history = [];
            if ($owner['type'] === 'guest') {
                if (!$this->hasGuestConversation($conversationId)) {
                    $this->error(404, 'conversation_not_found', 'Hãy bắt đầu một cuộc trò chuyện mới rồi thử lại.');
                }
                $history = $this->readTransientHistory($body['history'] ?? []);
            }

            $result = $this->assistant()->sendMessage($conversationId, $message, $owner, $history);
            if (!empty($result['not_found'])) $this->error(404, 'conversation_not_found', 'Không tìm thấy cuộc trò chuyện này.');
            $this->respond(['ok' => true, 'message' => $result['text'], 'cards' => $result['cards']]);
        });
    }

    private function guarded(callable $action): void
    {
        try {
            if (!$this->config()->isEnabled()) {
                $this->error(503, 'chatbot_disabled', 'Mình hiện chưa thể hỗ trợ qua khung chat. Bạn vui lòng liên hệ nhân viên FlyHigh.');
            }
            $action();
        } catch (ChatQuotaExceeded $error) {
            if ($error->getMessage() === 'conversation_limit') {
                $this->error(429, 'conversation_limit', 'Bạn đã có nhiều cuộc trò chuyện đang lưu. Hãy xóa một cuộc trò chuyện cũ rồi thử lại.');
            }
            $this->error(429, 'chat_limit_reached', 'Bạn đã đạt giới hạn trò chuyện. Vui lòng thử lại sau.');
        } catch (ChatProviderException $error) {
            error_log('FlyHigh chat response unavailable; category=' . preg_replace('/[^a-z0-9_-]/i', '', $error->getMessage()));
            $this->error($error->httpStatus, 'assistant_unavailable', 'Mình chưa thể cung cấp thông tin chính xác lúc này. Bạn vui lòng liên hệ nhân viên FlyHigh để được hỗ trợ.');
        } catch (Throwable $error) {
            error_log('FlyHigh chat endpoint failure; exception=' . get_class($error));
            $this->error(500, 'chat_error', 'Mình chưa thể cung cấp thông tin chính xác lúc này. Bạn vui lòng liên hệ nhân viên FlyHigh để được hỗ trợ.');
        }
    }

    private function assistant(): ChatAssistantService
    {
        if ($this->assistant === null) {
            $this->assistant = new ChatAssistantService(db_connection(), $this->config());
        }
        return $this->assistant;
    }

    private function config(): ChatConfig
    {
        return $this->config ??= new ChatConfig();
    }

    private function owner(): array
    {
        if (isset($_SESSION['user'])) {
            $userId = filter_var($_SESSION['user']['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $role = strtolower((string) ($_SESSION['user']['role'] ?? ''));
            if ($userId === false || $role !== 'customer') {
                $this->error(403, 'chat_unavailable_for_role', 'Trợ lý chat hiện chỉ dành cho khách hàng và khách vãng lai.');
            }
            return [
                'type' => 'user',
                'user_id' => (int) $userId,
                'usage_key' => hash('sha256', 'flyhigh-chat-user:' . (int) $userId),
            ];
        }

        $token = $_SESSION['_chat_guest_token'] ?? null;
        if (!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/D', $token)) {
            $token = bin2hex(random_bytes(32));
            $_SESSION['_chat_guest_token'] = $token;
        }
        $tokenHash = hash('sha256', $token);
        return ['type' => 'guest', 'guest_token_hash' => $tokenHash, 'usage_key' => $tokenHash];
    }

    private function requireCsrf(): void
    {
        $expected = $_SESSION['_csrf'] ?? null;
        $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        if (!is_string($expected) || $expected === '' || !is_string($provided) || !hash_equals($expected, $provided)) {
            $this->error(403, 'csrf_failed', 'Phiên gửi tin đã hết hạn. Tải lại trang rồi thử lại.');
        }
    }

    private function readJsonBody(): array
    {
        $contentType = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));
        if ($contentType !== 'application/json') $this->error(415, 'unsupported_content_type', 'Yêu cầu phải ở định dạng JSON.');
        $maximumBytes = 32768;
        $raw = file_get_contents('php://input', false, null, 0, $maximumBytes + 1);
        if (!is_string($raw) || strlen($raw) > $maximumBytes) $this->error(413, 'request_too_large', 'Tin nhắn vượt quá giới hạn cho phép.');
        try {
            $decoded = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $this->error(400, 'invalid_json', 'Không đọc được nội dung gửi lên. Vui lòng thử lại.');
        }
        if (!is_array($decoded)) $this->error(400, 'invalid_json', 'Không đọc được nội dung gửi lên. Vui lòng thử lại.');
        return $decoded;
    }

    private function readTransientHistory(mixed $history): array
    {
        if (!is_array($history)) $this->error(422, 'invalid_history', 'Lịch sử trao đổi tạm thời không hợp lệ.');
        $maximumMessages = $this->config()->maxHistoryTurns() * 2;
        if (count($history) > $maximumMessages) $this->error(422, 'history_too_long', 'Vui lòng bắt đầu cuộc trò chuyện mới rồi thử lại.');

        $maximumChars = min(6000, $this->config()->maxMessageChars() * $this->config()->maxHistoryTurns());
        $totalChars = 0;
        $validated = [];
        foreach ($history as $turn) {
            if (!is_array($turn) || !in_array($turn['role'] ?? null, ['user', 'assistant'], true)
                || !is_string($turn['content'] ?? null)) {
                $this->error(422, 'invalid_history', 'Lịch sử trao đổi tạm thời không hợp lệ.');
            }
            $content = trim($turn['content']);
            $length = mb_strlen($content, 'UTF-8');
            if ($content === '' || $length > $this->config()->maxMessageChars()) {
                $this->error(422, 'invalid_history', 'Lịch sử trao đổi tạm thời không hợp lệ.');
            }
            $totalChars += $length;
            if ($totalChars > $maximumChars) $this->error(422, 'history_too_long', 'Vui lòng bắt đầu cuộc trò chuyện mới rồi thử lại.');
            $validated[] = ['role' => $turn['role'], 'content' => $content];
        }
        return $validated;
    }

    private function rememberGuestConversation(string $id): void
    {
        $conversations = is_array($_SESSION['_chat_guest_conversation_ids'] ?? null)
            ? $_SESSION['_chat_guest_conversation_ids'] : [];
        $conversations[$id] = time();
        if (count($conversations) > 20) {
            asort($conversations, SORT_NUMERIC);
            $conversations = array_slice($conversations, -20, null, true);
        }
        $_SESSION['_chat_guest_conversation_ids'] = $conversations;
    }

    private function hasGuestConversation(string $id): bool
    {
        $conversations = $_SESSION['_chat_guest_conversation_ids'] ?? null;
        return is_array($conversations) && isset($conversations[$id])
            && preg_match('/\A[a-f0-9]{32}\z/D', $id) === 1;
    }

    private function forgetGuestConversation(string $id): bool
    {
        if (!$this->hasGuestConversation($id)) return false;
        unset($_SESSION['_chat_guest_conversation_ids'][$id]);
        return true;
    }

    private function error(int $status, string $code, string $message): never
    {
        $this->respond(['ok' => false, 'error' => ['code' => $code, 'message' => $message]], $status);
    }

    private function respond(array $body, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}
