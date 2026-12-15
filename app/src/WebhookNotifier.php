<?php

declare(strict_types=1);

namespace App;

use Closure;
use JsonException;
use RuntimeException;
use Throwable;

/** Best-effort HMAC-signed outbound webhooks; disabled when APP_WEBHOOK_URL is empty. */
final class WebhookNotifier
{
    private readonly string $url;
    private readonly string $secret;
    /** @var Closure(string, string, list<string>): int */
    private readonly Closure $sender;

    /** @param callable(string, string, list<string>): int|null $sender Test transport override. */
    public function __construct(?string $url = null, ?string $secret = null, ?callable $sender = null)
    {
        $this->url = trim($url ?? (getenv('APP_WEBHOOK_URL') ?: ''));
        $this->secret = $secret ?? (getenv('APP_WEBHOOK_SECRET') ?: '');
        $this->sender = $sender === null
            ? Closure::fromCallable([$this, 'sendWithCurl'])
            : Closure::fromCallable($sender);
    }

    /** @param array<string, mixed> $data */
    public function emit(string $event, array $data): void
    {
        try {
            $this->deliver($event, $data);
        } catch (Throwable $e) {
            // Webhooks must never change the result of an already-persisted CRUD operation.
            try {
                Log::error('webhook delivery failed', ['event' => $event, 'exception' => $e::class]);
            } catch (Throwable) {
                // Even a logging transport failure must not escape into the request handler.
            }
        }
    }

    /** @param array<string, mixed> $data */
    private function deliver(string $event, array $data): void
    {
        if ($this->url === '') {
            return;
        }
        if (!$this->isValidEndpoint()) {
            Log::error('webhook delivery skipped: URL must be an absolute HTTPS endpoint', ['event' => $event]);
            return;
        }
        if (strlen($this->secret) < 32) {
            Log::error('webhook delivery skipped: APP_WEBHOOK_SECRET must contain at least 32 bytes', ['event' => $event]);
            return;
        }

        $deliveryId = bin2hex(random_bytes(16));
        try {
            $body = json_encode([
                'id' => $deliveryId,
                'event' => $event,
                'occurred_at' => gmdate(DATE_ATOM),
                'data' => $data,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $e) {
            Log::error('webhook payload could not be encoded', ['event' => $event, 'exception' => $e::class]);
            return;
        }

        $signature = hash_hmac('sha256', $body, $this->secret);
        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
            'User-Agent: TrelloDevOpsWebhook/1.0',
            'X-Trello-Event: ' . $event,
            'X-Trello-Delivery: ' . $deliveryId,
            'X-Trello-Signature: sha256=' . $signature,
        ];

        try {
            $status = ($this->sender)($this->url, $body, $headers);
        } catch (Throwable $e) {
            // Do not log the URL, request body, or signing secret: endpoint URLs can contain credentials.
            Log::error('webhook delivery failed', ['event' => $event, 'exception' => $e::class]);
            return;
        }

        if ($status < 200 || $status >= 300) {
            Log::error('webhook endpoint returned a non-success status', ['event' => $event, 'http_status' => $status]);
            return;
        }

        Log::info('webhook delivered', ['event' => $event, 'delivery_id' => $deliveryId, 'http_status' => $status]);
    }

    private function isValidEndpoint(): bool
    {
        $parts = parse_url($this->url);
        return is_array($parts)
            && strtolower((string) ($parts['scheme'] ?? '')) === 'https'
            && isset($parts['host'])
            && $parts['host'] !== ''
            && !isset($parts['user'])
            && !isset($parts['pass'])
            && !isset($parts['fragment']);
    }

    /** @param list<string> $headers */
    private function sendWithCurl(string $url, string $body, array $headers): int
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('The PHP cURL extension is required for outbound webhooks.');
        }

        $handle = curl_init($url);
        if ($handle === false) {
            throw new RuntimeException('Unable to initialize the webhook HTTP client.');
        }

        $options = [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT_MS => 1000,
            CURLOPT_TIMEOUT_MS => 3000,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_MAXREDIRS => 0,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERAGENT => 'TrelloDevOpsWebhook/1.0',
            CURLOPT_WRITEFUNCTION => static fn ($curl, string $chunk): int => strlen($chunk),
        ];
        if (defined('CURLOPT_PROTOCOLS_STR')) {
            $options[CURLOPT_PROTOCOLS_STR] = 'https';
        } elseif (defined('CURLOPT_PROTOCOLS')) {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
        }

        if (!curl_setopt_array($handle, $options)) {
            curl_close($handle);
            throw new RuntimeException('Unable to configure the webhook HTTP client.');
        }

        $response = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $errorNumber = curl_errno($handle);
        curl_close($handle);

        if ($response === false) {
            throw new RuntimeException('Webhook HTTP transport failed with cURL error ' . $errorNumber . '.');
        }

        return $status;
    }
}
