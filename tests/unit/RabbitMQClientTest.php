<?php

namespace hiapi\heppy\tests\unit;

use hiapi\heppy\RabbitMQClient;
use hiapi\heppy\RabbitMQConnectionFactory;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AbstractConnection;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PhpAmqpLib\Message\AMQPMessage;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

/**
 * A request may wait in heppy's queue as long as hiapi waits for its reply,
 * and hiapi waits for it only until one deadline, which heppy is given too.
 */
#[AllowMockObjectsWithoutExpectations]
class RabbitMQClientTest extends TestCase
{
    private const START = 1764068233.5;

    private const REPLY_QUEUE = 'amq.gen-reply';

    private const HEPPY_QUEUE = 'heppy-test.epp';

    private ?AMQPMessage $published = null;

    /** @var float[] timeouts wait() was called with */
    private array $waits = [];

    /** @var array<string, mixed> options the connection was created with */
    private array $connectionOptions = [];

    /** @var array queue_declare() arguments of the reply queue */
    private array $replyQueueArguments = [];

    /**
     * @param float[] $clock what now() returns, call by call (the last value repeats)
     * @param array<callable(RabbitMQClient, AMQPMessage): void> $onWait one per wait() call
     */
    private function createClient(array $clock, array $onWait = []): RabbitMQClient
    {
        $channel = $this->createMock(AMQPChannel::class);
        $channel->method('queue_declare')->willReturnCallback(function (...$args) {
            $this->replyQueueArguments = $args[6] ?? [];

            return [self::REPLY_QUEUE, 0, 0];
        });
        $channel->method('basic_publish')->willReturnCallback(function (AMQPMessage $message) {
            $this->published = $message;
        });

        $connection = $this->createMock(AbstractConnection::class);
        $connection->method('channel')->willReturn($channel);

        $factory = $this->createMock(RabbitMQConnectionFactory::class);
        $factory->method('create')->willReturnCallback(function (array $hosts, array $options) use ($connection) {
            $this->connectionOptions = $options;

            return $connection;
        });

        $client = new class ([['host' => 'rabbitmq']], self::HEPPY_QUEUE, $factory, $clock) extends RabbitMQClient {
            public function __construct(array $connections, ?string $queue, RabbitMQConnectionFactory $factory, private array $clock)
            {
                parent::__construct($connections, $queue, $factory);
            }

            protected function now(): float
            {
                return count($this->clock) > 1 ? array_shift($this->clock) : $this->clock[0];
            }
        };

        $channel->method('wait')->willReturnCallback(function ($allowed, $nonBlocking, $timeout) use (&$onWait, $client) {
            $this->waits[] = $timeout;
            $answer = array_shift($onWait);
            if ($answer !== null) {
                $answer($client, $this->published);
            }
        });

        return $client;
    }

    private static function reply(string $body, string $correlationId): AMQPMessage
    {
        return new AMQPMessage($body, ['correlation_id' => $correlationId]);
    }

    private static function answer(): callable
    {
        return static function (RabbitMQClient $client, AMQPMessage $request): void {
            $client->onResponse(self::reply('{"result_code":"1000"}', $request->get('correlation_id')));
        };
    }

    private static function answerAnotherRequest(): callable
    {
        return static function (RabbitMQClient $client): void {
            $client->onResponse(self::reply('{"result_code":"1000"}', 'an-earlier-request'));
        };
    }

    public function testRequestWaitsInTheQueueAsLongAsItsReplyIsAwaited(): void
    {
        $this->createClient([self::START], [self::answer()])->request(['command' => 'domain:check']);

        $this->assertSame((string) (RabbitMQClient::REPLY_TIMEOUT * 1000), $this->published->get('expiration'));
        $this->assertSame(self::REPLY_QUEUE, $this->published->get('reply_to'));
    }

    public function testRequestTellsHeppyWhenHiapiStopsWaiting(): void
    {
        $this->createClient([self::START], [self::answer()])->request(['command' => 'domain:check']);

        $body = json_decode($this->published->getBody(), true);
        $this->assertSame('domain:check', $body['command']);
        $this->assertEqualsWithDelta(self::START + RabbitMQClient::REPLY_TIMEOUT, $body[RabbitMQClient::DEADLINE_KEY], 0.001);
    }

    public function testReplyIsReturned(): void
    {
        $reply = $this->createClient([self::START], [self::answer()])->request(['command' => 'domain:check']);

        $this->assertSame(['result_code' => '1000'], $reply);
        $this->assertSame([(float) RabbitMQClient::REPLY_TIMEOUT], $this->waits);
    }

    public function testReplyToAnotherRequestDoesNotExtendTheWait(): void
    {
        $this->createClient(
            [self::START, self::START, self::START + 12.5],
            [self::answerAnotherRequest(), self::answer()],
        )->request(['command' => 'domain:check']);

        $this->assertSame([20.0, 7.5], $this->waits);
    }

    public function testNoReplyByTheDeadlineTimesOut(): void
    {
        $client = $this->createClient(
            [self::START, self::START, self::START + RabbitMQClient::REPLY_TIMEOUT],
            [self::answerAnotherRequest()],
        );

        try {
            $client->request(['command' => 'domain:check']);
            $this->fail('AMQPTimeoutException expected');
        } catch (AMQPTimeoutException $e) {
            $this->assertSame(RabbitMQClient::REPLY_TIMEOUT, $e->getTimeout());
        }

        $this->assertCount(1, $this->waits);
    }

    public function testReplyQueueAndHeartbeatKeepTheirTenSeconds(): void
    {
        $this->createClient([self::START]);

        $this->assertSame(['I', 10_000], $this->replyQueueArguments['x-message-ttl']);
        $this->assertSame(10, $this->connectionOptions['heartbeat']);
    }
}
