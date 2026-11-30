<?php

namespace hiapi\heppy\module\Poll\tests\Unit;

use hiapi\heppy\module\Poll\Application\PollReceiver;
use hiapi\heppy\module\Poll\Domain\AckRefused;
use hiapi\heppy\module\Poll\Domain\PollMessage;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class PollReceiverTest extends TestCase
{
    private const TRANSFER = 'Transfer Requested.';

    public function testAckRefusedByTheRegistryLeavesThatMessageOut(): void
    {
        $queue = InMemoryPollQueue::withMessages([self::TRANSFER, self::TRANSFER]);
        $queue->failAck('102', new AckRefused('Command failed', 2400));

        $received = (new PollReceiver($queue))->receive(10);

        $this->assertSame(['101'], $this->ids($received));
    }

    public function testAnyOtherAckFailureKeepsTheMessage(): void
    {
        $queue = InMemoryPollQueue::withMessages([self::TRANSFER]);
        $queue->failAck('101', new RuntimeException('no reply'));

        $received = (new PollReceiver($queue))->receive(10);

        $this->assertSame(['101'], $this->ids($received));
    }

    public function testFailureAfterAcksReturnsTheAcknowledgedMessages(): void
    {
        $queue = InMemoryPollQueue::withMessages([self::TRANSFER, self::TRANSFER]);
        $queue->failHeadAfterAck(new RuntimeException('no reply'));

        $received = (new PollReceiver($queue))->receive(10);

        $this->assertSame(['101'], $this->ids($received));
    }

    public function testAckRefusedWithNothingReceivedThrows(): void
    {
        $queue = InMemoryPollQueue::withMessages([self::TRANSFER]);
        $queue->failAck('101', new AckRefused('Command failed', 2400));

        $this->expectException(AckRefused::class);

        (new PollReceiver($queue))->receive(10);
    }

    private function ids(array $received): array
    {
        return array_values(array_map(static fn (PollMessage $poll): string => $poll->id()->value(), $received));
    }
}
