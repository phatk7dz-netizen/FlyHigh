<?php
declare(strict_types=1);

final class ChatConfig
{
    public function provider(): string
    {
        $configured = trim((string) (getenv('CHATBOT_PROVIDER') ?: ''));
        $provider = strtolower($configured !== '' ? $configured : (trim((string) (getenv('GEMINI_API_KEY') ?: '')) !== '' ? 'gemini' : 'openai'));
        return in_array($provider, ['openai', 'gemini'], true) ? $provider : 'unsupported';
    }

    public function geminiApiKey(): string
    {
        if (getenv('APP_ENV') === 'test' && PHP_SAPI === 'cli-server' && getenv('CHATBOT_TEST_DISABLE_GEMINI_KEY') === '1') {
            return '';
        }
        return trim((string) (getenv('GEMINI_API_KEY') ?: ''));
    }

    public function geminiModel(): string
    {
        return trim((string) (getenv('GEMINI_MODEL') ?: ''));
    }

    public function apiKey(): string
    {
        return trim((string) (getenv('OPENAI_API_KEY') ?: ''));
    }

    public function model(): string
    {
        return trim((string) (getenv('OPENAI_MODEL') ?: ''));
    }

    public function isOpenAIConfigured(): bool
    {
        return $this->apiKey() !== '' && $this->model() !== '';
    }

    public function isGeminiConfigured(): bool
    {
        return $this->geminiApiKey() !== '' && $this->geminiModel() !== '';
    }

    public function isProviderConfigured(): bool
    {
        return match ($this->provider()) {
            'openai' => $this->isOpenAIConfigured(),
            'gemini' => $this->isGeminiConfigured(),
            default => false,
        };
    }

    public function isEnabled(): bool
    {
        $value = getenv('CHATBOT_ENABLED');
        return $value === false || $value === '' || filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function connectTimeout(): int
    {
        return $this->integer('CHATBOT_CONNECT_TIMEOUT', $this->integer('OPENAI_CONNECT_TIMEOUT', 5, 1, 15), 1, 15);
    }

    public function timeout(): int
    {
        return max($this->connectTimeout(), $this->integer('CHATBOT_TIMEOUT', $this->integer('OPENAI_TIMEOUT', 25, 5, 60), 5, 60));
    }

    public function maxOutputTokens(): int
    {
        return $this->integer('CHATBOT_MAX_OUTPUT_TOKENS', $this->integer('OPENAI_MAX_OUTPUT_TOKENS', 500, 100, 2000), 100, 2000);
    }

    public function maxHistoryTurns(): int
    {
        return $this->integer('CHAT_MAX_HISTORY_TURNS', 8, 1, 20);
    }

    public function maxMessageChars(): int
    {
        return $this->integer('CHAT_MAX_MESSAGE_CHARS', 1000, 1, 5000);
    }

    public function limit(string $name, int $default, int $maximum = 1000): int
    {
        return $this->integer($name, $default, 1, $maximum);
    }

    public function historyDays(string $name, int $default): int
    {
        return $this->integer($name, $default, 1, 365);
    }

    private function integer(string $name, int $default, int $minimum, int $maximum): int
    {
        $raw = getenv($name);
        if ($raw === false || $raw === '' || !ctype_digit((string) $raw)) return $default;
        return max($minimum, min($maximum, (int) $raw));
    }
}
