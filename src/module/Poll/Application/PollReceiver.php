<?php

namespace hiapi\heppy\module\Poll\Application;

use hiapi\heppy\module\Poll\Domain\AckRefused;
use hiapi\heppy\module\Poll\Domain\PollMessage;
use hiapi\heppy\module\Poll\Domain\PollQueue;
use Psr\Log\LoggerInterface;
use Throwable;

final class PollReceiver
{
    private const KEPT_AFTER_FAILURE = 'Poll run kept the received messages after a failure';

    public function __construct(
        private readonly PollQueue $queue,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return array<string, PollMessage> keyed by message id
     */
    public function receive(int $limit): array
    {
        $received = [];
        $head = $this->queue->head();
        for ($i = 0; $head !== null && $i < $limit; $i++) {
            try {
                $this->queue->ack($head->id());
                $received = $this->with($received, $head);
                $head = $this->queue->head();
            } catch (AckRefused $e) {
                if ($received === []) {
                    throw $e;
                }

                return $this->keptAfterFailure($received, $e);
            } catch (Throwable $e) {
                return $this->keptAfterFailure($this->with($received, $head), $e);
            }
        }

        return $received;
    }

    private function with(array $received, PollMessage $poll): array
    {
        $received[$poll->id()->value()] = $poll;

        return $received;
    }

    private function keptAfterFailure(array $received, Throwable $e): array
    {
        $this->logger->warning(self::KEPT_AFTER_FAILURE, [
            'exception' => $e,
            'kept' => array_map('strval', array_keys($received)),
        ]);

        return $received;
    }
}
