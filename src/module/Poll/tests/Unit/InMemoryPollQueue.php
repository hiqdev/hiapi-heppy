<?php

namespace hiapi\heppy\module\Poll\tests\Unit;

use hiapi\heppy\module\Poll\Domain\MessageId;
use hiapi\heppy\module\Poll\Domain\PollMessage;
use hiapi\heppy\module\Poll\Domain\PollQueue;
use Throwable;

final class InMemoryPollQueue implements PollQueue
{
    /** @var array<string, Throwable> */
    private array $ackFailures = [];

    private ?Throwable $headFailureAfterAck = null;

    /** @var list<string> */
    private array $acked = [];

    /**
     * @param list<PollMessage> $messages
     */
    public function __construct(private array $messages)
    {
    }

    /**
     * @param list<string> $texts
     */
    public static function withMessages(array $texts): self
    {
        $messages = [];
        foreach ($texts as $i => $text) {
            $messages[] = PollMessage::fromRow(['id' => (string) (101 + $i), 'message' => $text]);
        }

        return new self($messages);
    }

    public function failAck(string $id, Throwable $e): void
    {
        $this->ackFailures[$id] = $e;
    }

    public function failHeadAfterAck(Throwable $e): void
    {
        $this->headFailureAfterAck = $e;
    }

    public function head(): ?PollMessage
    {
        if ($this->headFailureAfterAck !== null && $this->acked !== []) {
            throw $this->headFailureAfterAck;
        }

        return $this->messages[0] ?? null;
    }

    public function ack(MessageId $id): void
    {
        if (isset($this->ackFailures[$id->value()])) {
            throw $this->ackFailures[$id->value()];
        }

        array_shift($this->messages);
        $this->acked[] = $id->value();
    }

    /**
     * @return list<string>
     */
    public function acked(): array
    {
        return $this->acked;
    }
}
