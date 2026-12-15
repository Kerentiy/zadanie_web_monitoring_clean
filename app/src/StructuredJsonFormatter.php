<?php

declare(strict_types=1);

namespace App;

use Monolog\Formatter\FormatterInterface;
use Monolog\Formatter\NormalizerFormatter;
use Monolog\LogRecord;

/** Keeps application log fields flat for the existing Graylog JSON pipeline. */
final class StructuredJsonFormatter implements FormatterInterface
{
    private NormalizerFormatter $normalizer;

    public function __construct()
    {
        $this->normalizer = new NormalizerFormatter();
    }

    public function format(LogRecord $record): string
    {
        $normalized = $this->normalizer->format($record);
        $context = (array) ($normalized['context'] ?? []);
        $extra = (array) ($normalized['extra'] ?? []);

        $fields = [];
        foreach ([$context, $extra] as $source) {
            foreach ($source as $key => $value) {
                if (in_array($key, ['time', 'log_level', 'message', 'request_id', 'route'], true)) {
                    continue;
                }
                $fields[$key] = $value;
            }
        }

        $entry = [
            'time' => $normalized['datetime'],
            'log_level' => strtolower((string) $normalized['level_name']),
            'message' => (string) $normalized['message'],
            'request_id' => (string) ($context['request_id'] ?? ''),
            'route' => (string) ($context['route'] ?? ''),
        ] + $fields;

        return json_encode($entry, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    }

    /** @param list<LogRecord> $records */
    public function formatBatch(array $records): string
    {
        return implode('', array_map($this->format(...), $records));
    }
}
