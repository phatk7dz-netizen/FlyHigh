<?php
declare(strict_types=1);

final class ChatAssistantService
{
    private ChatConversation $conversations;
    private ChatMessage $messages;
    private ChatUsage $usage;
    private ChatPrivacyService $privacy;
    private ChatContextService $context;
    private OpenAIResponsesService $openAI;
    private GeminiInteractionsService $gemini;
    private ChatFaqFallbackService $faqFallback;

    public function __construct(private PDO $db, private ChatConfig $config)
    {
        $this->conversations = new ChatConversation($db);
        $this->messages = new ChatMessage($db);
        $this->usage = new ChatUsage($db);
        $this->privacy = new ChatPrivacyService();
        $this->context = new ChatContextService($db);
        $this->openAI = new OpenAIResponsesService($config);
        $this->gemini = new GeminiInteractionsService($config);
        $this->faqFallback = new ChatFaqFallbackService();
    }

    public function createConversation(array $owner): array
    {
        if (($owner['type'] ?? '') === 'guest') {
            $now = gmdate(DATE_ATOM);
            return ['id' => bin2hex(random_bytes(16)), 'title' => 'Cuộc trò chuyện hiện tại', 'created_at' => $now, 'updated_at' => $now];
        }

        $days = $this->config->historyDays('CHAT_USER_HISTORY_DAYS', 30);
        return $this->conversations->create($owner, $days);
    }

    public function listConversations(array $owner): array
    {
        if (($owner['type'] ?? '') !== 'user') return [];
        return $this->conversations->listOwned($owner, 30);
    }

    public function getMessages(string $publicId, array $owner): ?array
    {
        if (($owner['type'] ?? '') !== 'user') return null;
        $conversation = $this->conversations->findOwned($publicId, $owner);
        if (!$conversation) return null;
        return $this->messages->listForConversation((int) $conversation['id']);
    }

    public function deleteConversation(string $publicId, array $owner): bool
    {
        if (($owner['type'] ?? '') !== 'user') return false;
        return $this->conversations->deleteOwned($publicId, $owner);
    }

    public function sendMessage(string $publicId, string $userText, array $owner, array $transientHistory = []): array
    {
        $isUser = ($owner['type'] ?? '') === 'user';
        $conversation = $isUser ? $this->conversations->findOwned($publicId, $owner) : null;
        if (($isUser && !$conversation) || (!$isUser && !preg_match('/\A[a-f0-9]{32}\z/D', $publicId))) {
            return ['not_found' => true];
        }

        $safeUserText = $this->privacy->redactForProvider($userText);

        $perMinute = $owner['type'] === 'user'
            ? $this->config->limit('CHAT_USER_PER_MINUTE_LIMIT', 5, 100)
            : $this->config->limit('CHAT_GUEST_PER_MINUTE_LIMIT', 3, 100);
        $perDay = $owner['type'] === 'user'
            ? $this->config->limit('CHAT_USER_DAILY_LIMIT', 50, 5000)
            : $this->config->limit('CHAT_GUEST_DAILY_LIMIT', 10, 1000);
        $reservation = $this->usage->reserve($owner, $perMinute, $perDay);
        $userMessageId = $isUser
            ? $this->messages->createPendingUser((int) $conversation['id'], $safeUserText)
            : null;

        try {
            if ($isUser) {
                $this->conversations->setInitialTitle((int) $conversation['id'], $safeUserText);
                $previous = $this->messages->recentComplete((int) $conversation['id'], $this->config->maxHistoryTurns() * 2);
            } else {
                $previous = $this->sanitizeTransientHistory($transientHistory);
            }
            $queryContext = $this->context->build($userText, $previous, $isUser ? (int) $owner['user_id'] : null);
            $history = [];
            foreach ($previous as $message) {
                $history[] = [
                    'role' => $message['role'],
                    'content' => $this->privacy->redactForProvider((string) $message['content']),
                ];
            }
            $history[] = ['role' => 'user', 'content' => $safeUserText];
            $workflowAnswer = $this->faqFallback->answerFlyHighWorkflow(
                $userText,
                $queryContext['facts'],
                $isUser
            );
            if ($workflowAnswer !== null) {
                $answer = ['text' => $workflowAnswer, 'input_tokens' => null, 'output_tokens' => null];
                $queryContext['cards'] = [];
            } elseif (!$this->config->isProviderConfigured()) {
                $answer = ['text' => $this->faqFallback->answer($userText, $queryContext['facts'], $isUser), 'input_tokens' => null, 'output_tokens' => null];
            } else {
                $publicFacts = array_diff_key($queryContext['facts'], ['customer_bookings' => true, 'requested_booking_code' => true]);
                try {
                    $answer = match ($this->config->provider()) {
                        'gemini' => $this->gemini->generate($history, $publicFacts),
                        'openai' => $this->openAI->generate($history, $publicFacts),
                        default => throw new ChatProviderException(503, 'Trợ lý FlyHigh đang tạm thời chưa sẵn sàng.', 'unsupported_provider'),
                    };
                } catch (ChatProviderException $providerError) {
                    error_log('FlyHigh chatbot fallback; category=' . preg_replace('/[^a-z0-9_-]/i', '', $providerError->getMessage()));
                    $answer = [
                        'text' => $this->faqFallback->answer($safeUserText, $queryContext['facts'], $isUser),
                        'input_tokens' => null,
                        'output_tokens' => null,
                    ];
                }
            }

            if ($this->containsInternalServiceDetails((string) ($answer['text'] ?? ''))) {
                $answer = [
                    'text' => $this->faqFallback->answer($safeUserText, $queryContext['facts'], $isUser),
                    'input_tokens' => null,
                    'output_tokens' => null,
                ];
            }

            if ($isUser) {
                $this->db->beginTransaction();
                try {
                    $this->messages->completeUser((int) $userMessageId);
                    $this->messages->createAssistant(
                        (int) $conversation['id'],
                        $answer['text'],
                        $answer['input_tokens'],
                        $answer['output_tokens']
                    );
                    $this->conversations->touch((int) $conversation['id']);
                    $this->usage->recordTokens($reservation, $answer['input_tokens'], $answer['output_tokens']);
                    $this->db->commit();
                } catch (Throwable $error) {
                    if ($this->db->inTransaction()) $this->db->rollBack();
                    throw $error;
                }
            } else {
                $this->usage->recordTokens($reservation, $answer['input_tokens'], $answer['output_tokens']);
            }

            return ['text' => $answer['text'], 'cards' => $queryContext['cards']];
        } catch (Throwable $error) {
            if (is_int($userMessageId)) {
                try {
                    $this->messages->failUser($userMessageId);
                } catch (Throwable) {
                    // Keep the original provider/database error for the controller.
                }
            }
            throw $error;
        }
    }

    private function sanitizeTransientHistory(array $history): array
    {
        $safe = [];
        foreach (array_slice($history, -($this->config->maxHistoryTurns() * 2)) as $message) {
            if (!is_array($message) || !in_array($message['role'] ?? null, ['user', 'assistant'], true)
                || !is_string($message['content'] ?? null)) continue;
            $content = trim($message['content']);
            if ($content === '' || mb_strlen($content, 'UTF-8') > $this->config->maxMessageChars()) continue;
            $safe[] = ['role' => $message['role'], 'content' => $this->privacy->redactForProvider($content)];
        }
        return $safe;
    }

    private function containsInternalServiceDetails(string $answer): bool
    {
        return preg_match('/\b(?:Gemini|OpenAI|AI|API|MySQL|SQL|backend|database|endpoint)\b|Google\s+AI|API\s*key|nhà cung cấp|mô hình\s+(?:AI|ngôn ngữ)|lỗi kết nối/iu', $answer) === 1;
    }
}
