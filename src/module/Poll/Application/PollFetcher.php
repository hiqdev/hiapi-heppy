<?php

namespace hiapi\heppy\module\Poll\Application;

use hiapi\heppy\module\Poll\Domain\AckRefused;
use hiapi\heppy\module\Poll\Domain\PollMessage;
use hiapi\heppy\module\Poll\Domain\PollQueue;
use Throwable;

final class PollFetcher
{
    public function __construct(private readonly PollQueue $queue)
    {
    }

    /**
     * @return array<string, PollMessage> keyed by message id
     */
    public function fetchNew(int $limit): array
    {
        $fetched = [];
        $head = $this->queue->head();
        for ($i = 0; $head !== null && $i < $limit; $i++) {
            try {
                $this->queue->ack($head->id());
                $fetched = $this->with($fetched, $head);
                $head = $this->queue->head();
            } catch (AckRefused $e) {
                return $this->fetchedOrThrow($fetched, $e);
            } catch (Throwable $e) {
                return $this->with($fetched, $head);
            }
        }

        return $fetched;
    }

    private function with(array $fetched, PollMessage $poll): array
    {
        $fetched[$poll->id()->value()] = $poll;

        return $fetched;
    }

    private function fetchedOrThrow(array $fetched, AckRefused $e): array
    {
        if ($fetched === []) {
            throw $e;
        }

        return $fetched;
    }
}
