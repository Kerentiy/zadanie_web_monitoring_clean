<?php

declare(strict_types=1);

use App\StructuredJsonFormatter;
use Monolog\Level;
use Monolog\LogRecord;

describe('Monolog structured JSON formatter', function (): void {
    it('keeps correlation and event fields flat for Graylog', function (): void {
        $record = new LogRecord(
            new DateTimeImmutable('2026-12-08T12:30:00+00:00'),
            'app',
            Level::Error,
            'cron task failed',
            [
                'request_id' => 'req-123',
                'route' => '/api/cards/:id',
                'job' => 'cleanup_sessions',
                'exception' => new RuntimeException('database unavailable'),
            ],
        );

        $line = (new StructuredJsonFormatter())->format($record);
        $entry = json_decode($line, true, 512, JSON_THROW_ON_ERROR);

        expect($entry['log_level'])->toBe('error');
        expect($entry['message'])->toBe('cron task failed');
        expect($entry['request_id'])->toBe('req-123');
        expect($entry['route'])->toBe('/api/cards/:id');
        expect($entry['job'])->toBe('cleanup_sessions');
        expect($entry['exception']['class'])->toBe(RuntimeException::class);
        expect(array_key_exists('context', $entry))->toBe(false);
        expect(str_ends_with($line, "\n"))->toBe(true);
    });

    it('formats batches as newline-delimited JSON records', function (): void {
        $formatter = new StructuredJsonFormatter();
        $records = [
            new LogRecord(new DateTimeImmutable(), 'app', Level::Info, 'one'),
            new LogRecord(new DateTimeImmutable(), 'app', Level::Info, 'two'),
        ];

        $lines = explode("\n", trim($formatter->formatBatch($records)));
        expect(count($lines))->toBe(2);
        expect(json_decode($lines[0], true, 512, JSON_THROW_ON_ERROR)['message'])->toBe('one');
        expect(json_decode($lines[1], true, 512, JSON_THROW_ON_ERROR)['message'])->toBe('two');
    });
});
