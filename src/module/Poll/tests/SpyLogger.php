<?php

namespace hiapi\heppy\module\Poll\tests;

use Psr\Log\AbstractLogger;

final class SpyLogger extends AbstractLogger
{
    /** @var list<array{level: string, message: string, context: array}> */
    private array $records = [];

    public function log($level, $message, array $context = []): void
    {
        $this->records[] = ['level' => (string) $level, 'message' => (string) $message, 'context' => $context];
    }

    /**
     * @return list<array{level: string, message: string, context: array}>
     */
    public function records(): array
    {
        return $this->records;
    }
}
