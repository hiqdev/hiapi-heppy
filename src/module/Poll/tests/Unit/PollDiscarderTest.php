<?php

namespace hiapi\heppy\module\Poll\tests\Unit;

use hiapi\heppy\module\Poll\Application\PollDiscarder;
use hiapi\heppy\module\Poll\Domain\UnsupportedPoll;
use PHPUnit\Framework\TestCase;

class PollDiscarderTest extends TestCase
{
    public function testStopsAtTheFirstSupportedMessage(): void
    {
        $queue = InMemoryPollQueue::withMessages(['Unused Objects Policy', 'Transfer Requested.', 'Unused Objects Policy']);

        $discarded = (new PollDiscarder($queue, new UnsupportedPoll()))->discardLeadingUnsupported();

        $this->assertSame(['101'], array_map(static fn ($poll): string => $poll->id()->value(), $discarded));
        $this->assertSame(['101'], $queue->acked());
    }
}
