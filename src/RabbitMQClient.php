<?php
/**
 * hiAPI hEPPy plugin
 *
 * @link      https://github.com/hiqdev/hiapi-heppy
 * @package   hiapi-heppy
 * @license   BSD-3-Clause
 * @copyright Copyright (c) 2017, HiQDev (http://hiqdev.com/)
 */

namespace hiapi\heppy;

use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Exception\AMQPHeartbeatMissedException;
use PhpAmqpLib\Exception\AMQPTimeoutException;

/**
 * RabbitMQ Client
 */
class RabbitMQClient implements ClientInterface
{
    /** Seconds hiapi waits for heppy's reply to a request */
    public const REPLY_TIMEOUT = 20;

    /**
     * Request body key: the unix time at which hiapi stops waiting for the
     * reply. heppy does not send a command to the registry after it, so a
     * request may wait in the queue for the whole REPLY_TIMEOUT.
     */
    public const DEADLINE_KEY = '_deadline';

    /** Seconds a request may wait in heppy's queue: as long as its reply is awaited */
    private const REQUEST_TTL = self::REPLY_TIMEOUT;

    /** Seconds a reply may wait in hiapi's reply queue; a late one is dropped unread */
    private const REPLY_QUEUE_TTL = 10;

    private const HEARTBEAT = 10;

    protected $connection;

    protected $queue;

    protected $channel;

    protected $callback_queue;

    protected $correlation_id;

    protected $reply;

    private array $connections;

    private RabbitMQConnectionFactory $connectionFactory;

    public function __construct(
        array $connections,
        ?string $queue = '',
        ?RabbitMQConnectionFactory $connectionFactory = null,
    ) {
        $this->connections = $connections;
        $this->connectionFactory = $connectionFactory ?? new RabbitMQConnectionFactory();
        $this->queue = $queue;
        $this->open();
    }

    private function open(): void
    {
        $this->connection = $this->connectionFactory->create($this->connections, [
            'heartbeat' => self::HEARTBEAT,
        ]);
        $this->channel = $this->connection->channel();
        $this->callback_queue = $this->startCallbackQueue($this->channel);
    }

    protected function startCallbackQueue($channel)
    {
        [$callback_queue, ,] = $channel->queue_declare(
            '',
            false,
            false,
            true,
            false,
            false,
            [
                'x-message-ttl' => ['I', self::REPLY_QUEUE_TTL * 1_000], // Time in milliseconds
            ]
        );
        $channel->basic_consume(
            $callback_queue,
            '',
            false,
            false,
            false,
            false,
            [$this, 'onResponse']
        );

        return $callback_queue;
    }

    public function onResponse(AMQPMessage $message)
    {
        if ($message->get('correlation_id') === $this->correlation_id) {
            $this->reply = $message->body;
        }
    }

    public function request(array $data): array
    {
        $this->correlation_id = uniqid();
        $deadline = $this->now() + self::REPLY_TIMEOUT;
        $data[self::DEADLINE_KEY] = $deadline;

        $query = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        try {
            $this->publish($query);
        } catch (AMQPHeartbeatMissedException $e) {
            $this->open();
            $this->publish($query);
        }

        // A reply to an earlier request may arrive first: keep waiting, but
        // only until the same deadline, which heppy was given too.
        $this->reply = null;
        while (!$this->reply) {
            $this->channel->wait(null, false, $this->secondsLeft($deadline));
        }

        return json_decode($this->reply, true);
    }

    /**
     * @throws AMQPTimeoutException when the deadline has passed
     */
    private function secondsLeft(float $deadline): float
    {
        $left = $deadline - $this->now();
        if ($left <= 0) {
            // wait() with a zero timeout would wait for ever
            throw new AMQPTimeoutException(sprintf('No reply within %d sec', self::REPLY_TIMEOUT), self::REPLY_TIMEOUT);
        }

        return $left;
    }

    protected function now(): float
    {
        return microtime(true);
    }

    private function publish(string $query): void
    {
        $msg = new AMQPMessage($query, [
            'correlation_id'    => $this->correlation_id,
            'reply_to'          => $this->callback_queue,
            'expiration'        => (string) (self::REQUEST_TTL * 1_000), // Time in milliseconds
        ]);
        $this->channel->basic_publish($msg, '', $this->queue);
    }
}
