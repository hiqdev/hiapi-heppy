<?php

namespace hiapi\heppy\module\Poll\tests\Integration;

use hiapi\heppy\module\Poll\Infrastructure\EppPollQueue;
use hiapi\heppy\RabbitMQClient;
use hiapi\heppy\tests\unit\Stubs\HeppyToolStub;
use hiapi\heppy\tests\unit\TestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;

#[AllowMockObjectsWithoutExpectations]
class EppPollQueueTest extends TestCase
{
    private const TRANSFER_MESSAGE = 'Transfer Requested.';

    public function testHeadReturnsQueueMessage(): void
    {
        $client = $this->createMock(RabbitMQClient::class);
        $client->method('request')->willReturn([
            'result_code' => '1301',
            'result_msg'  => self::TRANSFER_MESSAGE,
            'msgID'       => '101',
            'msgCount'    => '2',
            'qDate'       => '2026-10-13T10:57:00.0Z',
            'name'        => 'example.net',
        ]);
        $tool = new HeppyToolStub($this->mockBase(), []);
        $tool->setClient($client);

        $poll = (new EppPollQueue($tool))->head();

        $this->assertSame(self::TRANSFER_MESSAGE, $poll->message());
        $this->assertSame('101', $poll->id()->value());
    }
}
