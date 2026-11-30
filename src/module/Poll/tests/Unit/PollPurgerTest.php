<?php

namespace hiapi\heppy\module\Poll\tests\Unit;

use hiapi\heppy\module\Poll\Application\PollPurger;
use hiapi\heppy\module\Poll\Domain\UnsupportedPoll;
use PHPUnit\Framework\TestCase;

class PollPurgerTest extends TestCase
{
    public function testStopsAtTheFirstSupportedMessage(): void
    {
        $queue = InMemoryPollQueue::withMessages(['Unused Objects Policy', 'Transfer Requested.', 'Unused Objects Policy']);

        $deleted = (new PollPurger($queue, new UnsupportedPoll()))->deleteUnsupported();

        $this->assertSame(['101'], array_map(static fn ($poll): string => $poll->id()->value(), $deleted));
        $this->assertSame(['101'], $queue->acked());
    }
}
