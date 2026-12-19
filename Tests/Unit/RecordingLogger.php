<?php

declare(strict_types=1);

namespace SASolutions\SaMfaFrontend\Tests\Unit;

use Psr\Log\AbstractLogger;

/** Collects log records: [level, message, context]. */
final class RecordingLogger extends AbstractLogger
{
    public array $records = [];

    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->records[] = [(string)$level, (string)$message, $context];
    }

    public function messages(string $level): array
    {
        return array_values(array_map(static fn (array $r): string => $r[1], array_filter($this->records, static fn (array $r): bool => $r[0] === $level)));
    }
}
