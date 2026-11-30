<?php

namespace hiapi\heppy\module\Poll\Application;

use hiapi\heppy\module\Poll\Domain\AckRefused;
use hiapi\heppy\module\Poll\Domain\PollMessage;
use hiapi\heppy\module\Poll\Domain\PollQueue;
use Throwable;

final class PollReceiver
{
    public function __construct(private readonly PollQueue $queue)
    {
    }

    /**
     * @return array<string, PollMessage> keyed by message id
     */
    public function receive(int $limit): array
    {
        $received = [];
        $head = $this->queue->head();
        for ($i = 0; $head !== null && $i < $limit; $i++) {
            try {
                $this->queue->ack($head->id());
                $received = $this->with($received, $head);
                $head = $this->queue->head();
            } catch (AckRefused $e) {
                return $this->receivedOrThrow($received, $e);
            } catch (Throwable $e) {
                return $this->with($received, $head);
            }
        }

        return $received;
    }

    private function with(array $received, PollMessage $poll): array
    {
        $received[$poll->id()->value()] = $poll;

        return $received;
    }

    private function receivedOrThrow(array $received, AckRefused $e): array
    {
        if ($received === []) {
            throw $e;
        }

        return $received;
    }
}
