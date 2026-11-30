<?php

namespace hiapi\heppy\module\Poll\tests\Unit;

use hiapi\heppy\module\Poll\Application\PollFetcher;
use hiapi\heppy\module\Poll\Domain\AckRefused;
use hiapi\heppy\module\Poll\Domain\PollMessage;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class PollFetcherTest extends TestCase
{
    private const TRANSFER = 'Transfer Requested.';

    public function testAckRefusedByTheRegistryLeavesThatMessageOut(): void
    {
        $queue = InMemoryPollQueue::withMessages([self::TRANSFER, self::TRANSFER]);
        $queue->failAck('102', new AckRefused('Command failed', 2400));

        $fetched = (new PollFetcher($queue))->fetchNew(10);

        $this->assertSame(['101'], $this->ids($fetched));
    }

    public function testAnyOtherAckFailureKeepsTheMessage(): void
    {
        $queue = InMemoryPollQueue::withMessages([self::TRANSFER]);
        $queue->failAck('101', new RuntimeException('no reply'));

        $fetched = (new PollFetcher($queue))->fetchNew(10);

        $this->assertSame(['101'], $this->ids($fetched));
    }

    public function testFailureAfterAcksReturnsTheAcknowledgedMessages(): void
    {
        $queue = InMemoryPollQueue::withMessages([self::TRANSFER, self::TRANSFER]);
        $queue->failHeadAfterAck(new RuntimeException('no reply'));

        $fetched = (new PollFetcher($queue))->fetchNew(10);

        $this->assertSame(['101'], $this->ids($fetched));
    }

    public function testAckRefusedWithNothingFetchedThrows(): void
    {
        $queue = InMemoryPollQueue::withMessages([self::TRANSFER]);
        $queue->failAck('101', new AckRefused('Command failed', 2400));

        $this->expectException(AckRefused::class);

        (new PollFetcher($queue))->fetchNew(10);
    }

    private function ids(array $fetched): array
    {
        return array_values(array_map(static fn (PollMessage $poll): string => $poll->id()->value(), $fetched));
    }
}
