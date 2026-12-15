<?php

declare(strict_types=1);

use App\WebhookNotifier;

describe('HMAC-signed outbound webhooks', function (): void {
    it('sends a verifiable event envelope with correlation headers', function (): void {
        $captured = [];
        $sender = static function (string $url, string $body, array $headers) use (&$captured): int {
            $captured = ['url' => $url, 'body' => $body, 'headers' => $headers];
            return 202;
        };
        $secret = str_repeat('s', 32);
        $notifier = new WebhookNotifier('https://hooks.example.test/events', $secret, $sender);

        $notifier->emit('card.created', ['id' => 42, 'title' => 'Write tests']);

        $payload = json_decode($captured['body'], true, 512, JSON_THROW_ON_ERROR);
        expect($captured['url'])->toBe('https://hooks.example.test/events');
        expect($payload['event'])->toBe('card.created');
        expect($payload['data'])->toBe(['id' => 42, 'title' => 'Write tests']);
        expect(strlen($payload['id']))->toBe(32);
        expect(in_array('X-Trello-Event: card.created', $captured['headers'], true))->toBe(true);
        expect(in_array(
            'X-Trello-Signature: sha256=' . hash_hmac('sha256', $captured['body'], $secret),
            $captured['headers'],
            true,
        ))->toBe(true);
    });

    it('does not let transport failures escape into the CRUD request', function (): void {
        $sender = static function (): int {
            throw new RuntimeException('simulated transport failure');
        };

        $thrown = false;
        try {
            (new WebhookNotifier('https://hooks.example.test/events', str_repeat('s', 32), $sender))
                ->emit('card.updated', ['id' => 42]);
        } catch (Throwable) {
            $thrown = true;
        }

        expect($thrown)->toBe(false);
    });

    it('does nothing when the integration is not configured', function (): void {
        $called = false;
        $sender = static function () use (&$called): int {
            $called = true;
            return 200;
        };

        (new WebhookNotifier('', str_repeat('s', 32), $sender))->emit('board.created', ['id' => 1]);

        expect($called)->toBe(false);
    });
});
