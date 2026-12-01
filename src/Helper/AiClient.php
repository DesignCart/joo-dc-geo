<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  Content.dc_geo
 *
 * @author      Paweł Nosko
 * @copyright   Copyright (C) Design Cart. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Plugin\Content\Dcgeo\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Joomla\Http\HttpFactory;

/**
 * Chat completion against DeepSeek or OpenAI. Both speak the same request shape.
 */
final class AiClient
{
    private const ENDPOINTS = [
        'deepseek' => 'https://api.deepseek.com/chat/completions',
        'openai'   => 'https://api.openai.com/v1/chat/completions',
    ];

    private const MODELS = [
        'deepseek' => 'deepseek-flash',
        'openai'   => 'gpt-4o-mini',
    ];

    public function __construct(
        private readonly string $provider,
        private readonly string $apiKey,
        private readonly string $model = '',
    ) {
    }

    public function hasKey(): bool
    {
        return $this->apiKey !== '';
    }

    public function summarize(string $instruction, string $title, string $html, int $words): string
    {
        $provider = $this->provider();
        $article  = ArticlePlainText::plain($html);
        $title    = trim($title);

        if ($article === '' && $title === '') {
            throw new \RuntimeException(Text::_('PLG_CONTENT_DC_GEO_ERROR_EMPTY'));
        }

        $words = max(20, min(500, $words));
        $body  = trim($instruction) !== ''
            ? trim($instruction)
            : Text::_('PLG_CONTENT_DC_GEO_PROMPT_DEFAULT');

        $user = $body
            . "\n\nMaximum length: " . $words . " words. Write in the same language as the article. Return only the answer."
            . "\n\nTitle: " . $title
            . "\n\n" . $article;

        $payload = [
            'model'       => $this->model !== '' ? $this->model : self::MODELS[$provider],
            'temperature' => 0.2,
            'max_tokens'  => max(64, $words * 4),
            'messages'    => [
                [
                    'role'    => 'system',
                    'content' => 'You write the quick answer shown above an article for readers and AI crawlers. Return only the answer text.',
                ],
                [
                    'role'    => 'user',
                    'content' => $user,
                ],
            ],
        ];

        // DeepSeek thinks by default and spends max_tokens on reasoning, leaving content empty.
        if ($provider === 'deepseek') {
            $payload['thinking'] = ['type' => 'disabled'];
        }

        try {
            $answer = $this->request(self::ENDPOINTS[$provider], $payload);
        } catch (\RuntimeException $exception) {
            $message = strtolower($exception->getMessage());

            if (str_contains($message, 'temperature')) {
                unset($payload['temperature']);
                $answer = $this->request(self::ENDPOINTS[$provider], $payload);
            } elseif (str_contains($message, 'max_tokens')) {
                $limit = $payload['max_tokens'];
                unset($payload['max_tokens']);
                $payload['max_completion_tokens'] = $limit;
                $answer = $this->request(self::ENDPOINTS[$provider], $payload);
            } elseif (str_contains($message, 'thinking')) {
                unset($payload['thinking']);
                $answer = $this->request(self::ENDPOINTS[$provider], $payload);
            } else {
                throw $exception;
            }
        }

        $answer = $this->cleanup($answer);

        if ($answer === '') {
            throw new \RuntimeException(Text::_('PLG_CONTENT_DC_GEO_ERROR_EMPTY_RESPONSE'));
        }

        return ArticlePlainText::limitWords($answer, $words);
    }

    /**
     * Short live request used by the plugin settings button.
     *
     * @return array{ok: bool, headline: string, rows: list<array{label: string, value: string}>}
     */
    public function probe(string $keySource): array
    {
        $rows = [];
        $add  = static function (string $label, string $value) use (&$rows): void {
            if ($value === '') {
                return;
            }

            $rows[] = ['label' => $label, 'value' => $value];
        };

        $provider = isset(self::ENDPOINTS[$this->provider]) ? $this->provider : '';
        $model    = $provider !== '' ? ($this->model !== '' ? $this->model : self::MODELS[$provider]) : $this->model;
        $endpoint = $provider !== '' ? self::ENDPOINTS[$provider] : '';

        $add(Text::_('PLG_CONTENT_DC_GEO_REPORT_PROVIDER'), $this->providerLabel($provider));
        $add(Text::_('PLG_CONTENT_DC_GEO_REPORT_MODEL'), $model !== '' ? $model : '—');
        $add(Text::_('PLG_CONTENT_DC_GEO_REPORT_ENDPOINT'), $endpoint !== '' ? $endpoint : '—');
        $add(Text::_('PLG_CONTENT_DC_GEO_REPORT_KEY'), $this->keyLine($keySource));

        if ($provider === '' || $this->apiKey === '') {
            return $this->report(false, $rows);
        }

        $payload = [
            'model'       => $model,
            'temperature' => 0,
            'max_tokens'  => 16,
            'messages'    => [
                [
                    'role'    => 'user',
                    'content' => 'Reply with exactly the word OK.',
                ],
            ],
        ];

        if ($provider === 'deepseek') {
            $payload['thinking'] = ['type' => 'disabled'];
        }

        $attempts = [];
        $result   = null;

        for ($number = 1; $number <= 3; $number++) {
            $result     = $this->send($endpoint, $payload);
            $attempts[] = $number . '. ' . $this->attemptLine($payload, $result);

            if ($result['transportError'] !== '' || ($result['status'] >= 200 && $result['status'] < 300)) {
                break;
            }

            if (!$this->relaxPayload($payload, $result)) {
                break;
            }
        }

        $add(Text::_('PLG_CONTENT_DC_GEO_REPORT_ATTEMPTS'), implode("\n", $attempts));

        if (!\is_array($result)) {
            return $this->report(false, $rows);
        }

        $json = \is_array($result['json']) ? $result['json'] : [];
        $add(Text::_('PLG_CONTENT_DC_GEO_REPORT_HTTP'), $result['status'] > 0 ? (string) $result['status'] : Text::_('PLG_CONTENT_DC_GEO_REPORT_NO_HTTP'));
        $add(Text::_('PLG_CONTENT_DC_GEO_REPORT_TIME'), $result['ms'] . ' ms');
        $add(Text::_('PLG_CONTENT_DC_GEO_REPORT_REQUEST'), $this->requestId($result, $json));
        $add(Text::_('PLG_CONTENT_DC_GEO_REPORT_MODEL_RETURNED'), trim((string) ($json['model'] ?? '')));

        $message = $result['transportError'] !== '' ? $result['transportError'] : $this->errorDetail($json);
        $content = $this->messageText($json['choices'][0]['message']['content'] ?? '');
        $reason  = $this->messageText($json['choices'][0]['message']['reasoning_content'] ?? '');
        $finish  = trim((string) ($json['choices'][0]['finish_reason'] ?? ''));
        $usage   = $this->usageLine($json['usage'] ?? null);

        $ok = $result['status'] >= 200 && $result['status'] < 300 && $content !== '';

        if ($result['status'] >= 200 && $result['status'] < 300 && $content === '') {
            $message = Text::_('PLG_CONTENT_DC_GEO_REPORT_EMPTY_ANSWER');

            if ($reason !== '') {
                $message .= ' ' . Text::_('PLG_CONTENT_DC_GEO_REPORT_REASONING');
            }
        }

        $add(Text::_('PLG_CONTENT_DC_GEO_REPORT_FINISH'), $finish);
        $add(Text::_('PLG_CONTENT_DC_GEO_REPORT_ANSWER'), $content !== '' ? $this->clip($content, 500) : $this->clip($reason, 500));
        $add(Text::_('PLG_CONTENT_DC_GEO_REPORT_USAGE'), $usage);
        $add(Text::_('PLG_CONTENT_DC_GEO_REPORT_ERROR_TYPE'), trim((string) ($json['error']['type'] ?? '')));
        $add(Text::_('PLG_CONTENT_DC_GEO_REPORT_ERROR_CODE'), trim((string) ($json['error']['code'] ?? '')));
        $add(Text::_('PLG_CONTENT_DC_GEO_REPORT_MESSAGE'), $this->clip($this->redact($message)));
        $add(Text::_('PLG_CONTENT_DC_GEO_REPORT_EXCEPTION'), $result['exception'] !== '' ? $result['exception'] : '');

        if (!$ok) {
            $add(Text::_('PLG_CONTENT_DC_GEO_REPORT_BODY'), $this->clip($this->redact($result['body'])));
        }

        $add(Text::_('PLG_CONTENT_DC_GEO_REPORT_HEADERS'), $result['headers']);

        return $this->report($ok, $rows);
    }

    private function provider(): string
    {
        if ($this->apiKey === '') {
            throw new \RuntimeException(Text::_('PLG_CONTENT_DC_GEO_ERROR_NO_KEY'));
        }

        if (!isset(self::ENDPOINTS[$this->provider])) {
            throw new \RuntimeException(Text::_('PLG_CONTENT_DC_GEO_ERROR_PROVIDER'));
        }

        return $this->provider;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function request(string $url, array $payload): string
    {
        $sent = $this->send($url, $payload);

        if ($sent['transportError'] !== '') {
            throw new \RuntimeException($this->publicMessage($sent['transportError']));
        }

        $status = $sent['status'];
        $raw    = $sent['body'];
        $data   = $sent['json'];

        if ($status < 200 || $status >= 300) {
            $detail = '';

            if (\is_array($data)) {
                $detail = (string) ($data['error']['message'] ?? $data['message'] ?? '');
            }

            $message = 'HTTP ' . $status . ($detail !== '' ? ': ' . $detail : '');

            throw new \RuntimeException($this->publicMessage($message));
        }

        $content = \is_array($data) ? ($data['choices'][0]['message']['content'] ?? '') : '';

        if (!\is_string($content) || trim($content) === '') {
            throw new \RuntimeException(Text::_('PLG_CONTENT_DC_GEO_ERROR_EMPTY_RESPONSE'));
        }

        return $content;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{status: int, body: string, json: array<string, mixed>|null, headers: string, ms: int, transportError: string, exception: string}
     */
    private function send(string $url, array $payload): array
    {
        $empty = [
            'status'         => 0,
            'body'           => '',
            'json'           => null,
            'headers'        => '',
            'ms'             => 0,
            'transportError' => '',
            'exception'      => '',
        ];
        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        if ($encoded === false) {
            $empty['transportError'] = Text::_('PLG_CONTENT_DC_GEO_ERROR_API');

            return $empty;
        }

        $started = microtime(true);

        try {
            $http = (new HttpFactory())->getHttp([
                'timeout'   => 25,
                'userAgent' => 'DesignCartGeo/1.0',
            ]);
            $response = $http->post(
                $url,
                $encoded,
                [
                    'Content-Type'  => 'application/json',
                    'Accept'        => 'application/json',
                    'Authorization' => 'Bearer ' . $this->apiKey,
                ]
            );
        } catch (\Throwable $exception) {
            $empty['ms']             = (int) round((microtime(true) - $started) * 1000);
            $empty['exception']      = $exception::class;
            $empty['transportError'] = $this->redact($exception->getMessage());

            return $empty;
        }

        $body = (string) $response->getBody();
        $json = json_decode($body, true);

        return [
            'status'         => $response->getStatusCode(),
            'body'           => $body,
            'json'           => \is_array($json) ? $json : null,
            'headers'        => $this->headerLines($response->getHeaders()),
            'ms'             => (int) round((microtime(true) - $started) * 1000),
            'transportError' => '',
            'exception'      => '',
        ];
    }

    /**
     * @param  list<array{label: string, value: string}>  $rows
     * @return array{ok: bool, headline: string, rows: list<array{label: string, value: string}>}
     */
    private function report(bool $ok, array $rows): array
    {
        array_unshift($rows, [
            'label' => Text::_('PLG_CONTENT_DC_GEO_REPORT_RESULT'),
            'value' => $ok ? Text::_('PLG_CONTENT_DC_GEO_REPORT_OK') : Text::_('PLG_CONTENT_DC_GEO_REPORT_FAIL'),
        ]);

        return [
            'ok'       => $ok,
            'headline' => $ok ? Text::_('PLG_CONTENT_DC_GEO_REPORT_OK') : Text::_('PLG_CONTENT_DC_GEO_REPORT_FAIL'),
            'rows'     => $rows,
        ];
    }

    private function providerLabel(string $provider): string
    {
        return match ($provider) {
            'deepseek' => 'DeepSeek',
            'openai'   => 'GPT (OpenAI)',
            default    => $this->provider !== '' ? $this->provider : '—',
        };
    }

    private function keyLine(string $source): string
    {
        $origin = match ($source) {
            'form'  => Text::_('PLG_CONTENT_DC_GEO_REPORT_KEY_FORM'),
            'saved' => Text::_('PLG_CONTENT_DC_GEO_REPORT_KEY_SAVED'),
            default => Text::_('PLG_CONTENT_DC_GEO_REPORT_KEY_MISSING'),
        };

        if ($this->apiKey === '') {
            return $origin;
        }

        $length = strlen($this->apiKey);
        $tail   = $length > 4 ? substr($this->apiKey, -4) : '';
        $mask   = str_repeat('•', min(12, max(0, $length - 4))) . $tail;

        return $mask . ' (' . $length . ', ' . $origin . ')';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array{status: int, ms: int, transportError: string, json: array<string, mixed>|null}  $result
     */
    private function attemptLine(array $payload, array $result): string
    {
        $bits = ['model=' . (string) ($payload['model'] ?? '')];

        if (isset($payload['thinking'])) {
            $bits[] = 'thinking=' . (string) ($payload['thinking']['type'] ?? '');
        }

        if (isset($payload['max_tokens'])) {
            $bits[] = 'max_tokens=' . (string) $payload['max_tokens'];
        }

        if (isset($payload['max_completion_tokens'])) {
            $bits[] = 'max_completion_tokens=' . (string) $payload['max_completion_tokens'];
        }

        $target = implode(', ', $bits);

        if ($result['transportError'] !== '') {
            return $target . ' → ' . $this->clip($result['transportError'], 300);
        }

        $line = $target . ' → HTTP ' . $result['status'] . ', ' . $result['ms'] . ' ms';
        $detail = $this->errorDetail(\is_array($result['json']) ? $result['json'] : []);

        if ($result['status'] < 200 || $result['status'] >= 300) {
            $line .= $detail !== '' ? ' — ' . $this->clip($detail, 300) : '';
        }

        return $line;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array{json: array<string, mixed>|null}  $result
     */
    private function relaxPayload(array &$payload, array $result): bool
    {
        $message = strtolower($this->errorDetail(\is_array($result['json']) ? $result['json'] : []));
        $changed = false;

        if (isset($payload['thinking']) && str_contains($message, 'thinking')) {
            unset($payload['thinking']);
            $changed = true;
        }

        if (isset($payload['temperature']) && str_contains($message, 'temperature')) {
            unset($payload['temperature']);
            $changed = true;
        }

        if (isset($payload['max_tokens']) && str_contains($message, 'max_tokens')) {
            $payload['max_completion_tokens'] = $payload['max_tokens'];
            unset($payload['max_tokens']);
            $changed = true;
        }

        return $changed;
    }

    /**
     * @param  array{headers: string, json: array<string, mixed>|null}  $result
     * @param  array<string, mixed>  $json
     */
    private function requestId(array $result, array $json): string
    {
        $id = trim((string) ($json['id'] ?? ''));

        if ($id !== '') {
            return $id;
        }

        if (preg_match('/^(?:x-request-id|x-openai-request-id|cf-ray):\s*(.+)$/mi', $result['headers'], $matches) === 1) {
            return trim($matches[1]);
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $json
     */
    private function errorDetail(array $json): string
    {
        $message = $json['error']['message'] ?? $json['message'] ?? '';

        return \is_string($message) ? trim($message) : '';
    }

    private function messageText(mixed $value): string
    {
        if (\is_string($value)) {
            return trim($value);
        }

        if (\is_array($value)) {
            $encoded = json_encode($value, JSON_UNESCAPED_UNICODE);

            return \is_string($encoded) ? trim($encoded) : '';
        }

        return '';
    }

    private function usageLine(mixed $usage): string
    {
        if (!\is_array($usage)) {
            return '';
        }

        $parts = [];

        foreach (['prompt_tokens', 'completion_tokens', 'total_tokens'] as $key) {
            if (isset($usage[$key]) && is_numeric($usage[$key])) {
                $parts[] = $key . ': ' . (int) $usage[$key];
            }
        }

        return implode(', ', $parts);
    }

    /**
     * @param  array<string, string[]>  $headers
     */
    private function headerLines(array $headers): string
    {
        $lines = [];

        foreach ($headers as $name => $values) {
            $name = strtolower((string) $name);

            if (\in_array($name, ['set-cookie', 'cookie', 'authorization'], true)) {
                continue;
            }

            $lines[] = $name . ': ' . $this->clip(implode(', ', $values), 240);

            if (\count($lines) >= 25) {
                break;
            }
        }

        return implode("\n", $lines);
    }

    private function redact(string $text): string
    {
        if ($this->apiKey !== '' && strlen($this->apiKey) > 6) {
            $text = str_replace($this->apiKey, '***', $text);
        }

        return trim($text);
    }

    private function clip(string $text, int $max = 1500): string
    {
        $text = trim($text);

        if ($text === '' || mb_strlen($text) <= $max) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, $max)) . '…';
    }

    private function cleanup(string $text): string
    {
        $text = trim(str_replace("\0", '', $text));
        $text = preg_replace('/^```[a-z0-9_-]*\s*|\s*```$/iu', '', $text) ?? $text;
        $text = preg_replace('/\*\*(.+?)\*\*/us', '$1', $text) ?? $text;
        $text = preg_replace('/^#{1,6}\s+/mu', '', $text) ?? $text;
        $text = trim($text);

        if (strlen($text) > 1 && $text[0] === '"' && str_ends_with($text, '"')) {
            $text = trim(substr($text, 1, -1));
        }

        return trim($text);
    }

    private function publicMessage(string $message): string
    {
        $message = trim(strip_tags($message));

        if ($message === '') {
            return Text::_('PLG_CONTENT_DC_GEO_ERROR_API');
        }

        if (mb_strlen($message) > 300) {
            $message = rtrim(mb_substr($message, 0, 300));
        }

        return $message;
    }
}
