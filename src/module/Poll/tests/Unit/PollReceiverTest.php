<?php

namespace hiapi\heppy\module\Poll\tests\Unit;

use hiapi\heppy\module\Poll\Application\PollReceiver;
use hiapi\heppy\module\Poll\Domain\AckRefused;
use hiapi\heppy\module\Poll\Domain\PollMessage;
use hiapi\heppy\module\Poll\tests\SpyLogger;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use RuntimeException;
use Throwable;

class PollReceiverTest extends TestCase
{
    private const TRANSFER = 'Transfer Requested.';

    private SpyLogger $logger;

    protected function setUp(): void
    {
        $this->logger = new SpyLogger();
    }

    public function testAckRefusedByTheRegistryLeavesThatMessageOutAndIsLogged(): void
    {
        $refusal = new AckRefused('Command failed', 2400);
        $queue = InMemoryPollQueue::withMessages([self::TRANSFER, self::TRANSFER]);
        $queue->failAck('102', $refusal);

        $received = $this->receiver($queue)->receive(10);

        $this->assertSame(['101'], $this->ids($received));
        $this->assertWarningLogged($refusal);
    }

    public function testAnyOtherAckFailureKeepsTheMessageAndIsLogged(): void
    {
        $failure = new RuntimeException('no reply');
        $queue = InMemoryPollQueue::withMessages([self::TRANSFER]);
        $queue->failAck('101', $failure);

        $received = $this->receiver($queue)->receive(10);

        $this->assertSame(['101'], $this->ids($received));
        $this->assertWarningLogged($failure);
    }

    public function testFailureAfterAcksReturnsTheAcknowledgedMessagesAndIsLogged(): void
    {
        $failure = new RuntimeException('no reply');
        $queue = InMemoryPollQueue::withMessages([self::TRANSFER, self::TRANSFER]);
        $queue->failHeadAfterAck($failure);

        $received = $this->receiver($queue)->receive(10);

        $this->assertSame(['101'], $this->ids($received));
        $this->assertWarningLogged($failure);
    }

    public function testRunWithoutFailureLogsNothing(): void
    {
        $queue = InMemoryPollQueue::withMessages([self::TRANSFER, self::TRANSFER]);

        $received = $this->receiver($queue)->receive(10);

        $this->assertSame(['101', '102'], $this->ids($received));
        $this->assertSame([], $this->logger->records());
    }

    public function testAckRefusedWithNothingReceivedThrowsWithoutLogging(): void
    {
        $queue = InMemoryPollQueue::withMessages([self::TRANSFER]);
        $queue->failAck('101', new AckRefused('Command failed', 2400));

        try {
            $this->receiver($queue)->receive(10);
            $this->fail('AckRefused was not thrown');
        } catch (AckRefused) {
        }

        $this->assertSame([], $this->logger->records());
    }

    private function receiver(InMemoryPollQueue $queue): PollReceiver
    {
        return new PollReceiver($queue, $this->logger);
    }

    private function assertWarningLogged(Throwable $failure): void
    {
        $records = $this->logger->records();
        $this->assertCount(1, $records);
        $this->assertSame(LogLevel::WARNING, $records[0]['level']);
        $this->assertSame($failure, $records[0]['context']['exception']);
    }

    private function ids(array $received): array
    {
        return array_values(array_map(static fn (PollMessage $poll): string => $poll->id()->value(), $received));
    }
}
