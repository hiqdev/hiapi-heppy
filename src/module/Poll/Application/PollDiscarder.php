<?php

namespace hiapi\heppy\module\Poll\Application;

use hiapi\heppy\module\Poll\Domain\PollMessage;
use hiapi\heppy\module\Poll\Domain\PollQueue;
use hiapi\heppy\module\Poll\Domain\UnsupportedPoll;

final class PollDiscarder
{
    public function __construct(
        private readonly PollQueue $queue,
        private readonly UnsupportedPoll $unsupported,
    ) {
    }

    /**
     * @return list<PollMessage>
     */
    public function discardLeadingUnsupported(): array
    {
        $discarded = [];
        $head = $this->queue->head();
        while ($head !== null && $this->unsupported->isSatisfiedBy($head)) {
            $this->queue->ack($head->id());
            $discarded[] = $head;
            $head = $this->queue->head();
        }

        return $discarded;
    }
}
