<?php

declare(strict_types=1);

namespace Proand\Bitrix\Files\Tests\Fixtures;

use Psr\Log\AbstractLogger;
use RuntimeException;

final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: mixed, message: mixed, context: array<mixed>}> */
    public array $records = [];

    public function __construct(private readonly bool $fails = false)
    {
    }

    /** @param array<mixed> $fields */
    #[\Override]
    public function log(mixed $severity, mixed $text, array $fields = []): void
    {
        if ($this->fails) {
            throw new RuntimeException(message: 'Transport unavailable.');
        }

        $this->records[] = ['level' => $severity, 'message' => $text, 'context' => $fields];
    }
}
