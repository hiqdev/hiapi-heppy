<?php

namespace hiapi\heppy\module\Poll\Domain;

interface PollQueue
{
    public function head(): ?PollMessage;

    /**
     * @throws AckRefused
     */
    public function ack(MessageId $id): void;
}
