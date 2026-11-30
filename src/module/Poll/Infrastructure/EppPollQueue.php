<?php

namespace hiapi\heppy\module\Poll\Infrastructure;

use hiapi\heppy\exceptions\EppErrorException;
use hiapi\heppy\HeppyTool;
use hiapi\heppy\module\Poll\Domain\AckRefused;
use hiapi\heppy\module\Poll\Domain\MessageId;
use hiapi\heppy\module\Poll\Domain\PollMessage;
use hiapi\heppy\module\Poll\Domain\PollQueue;

final class EppPollQueue implements PollQueue
{
    private const COMMAND = 'epp:poll';
    private const MESSAGE_QUEUED = 1301;
    private const EPP_ERROR_CODE_MIN = 2000;
    private const OBJECT_DOES_NOT_EXIST = 2303;
    private const DATE_FIELDS = ['action_date', 'request_date', 'time'];
    private const RETURNS = [
        'count' => 'msgCount',
        'request_date' => 'reDate',
        'type' => 'trStatus',
        'name' => 'name',
        'id' => 'msgID',
        'request_client' => 'reID',
        'action_date' => 'acDate',
        'action_client' => 'acID',
        'message' => 'result_msg',
        'time' => 'exDate',
    ];

    public function __construct(private readonly HeppyTool $tool)
    {
    }

    public function head(): ?PollMessage
    {
        $reply = $this->tool->commonRequest(self::COMMAND, ['op' => 'req'], self::RETURNS);
        if ((int) $reply['result_code'] !== self::MESSAGE_QUEUED) {
            return null;
        }

        return PollMessage::fromRow($this->toRow($reply));
    }

    public function ack(MessageId $id): void
    {
        try {
            $this->tool->commonRequest(self::COMMAND, ['op' => 'ack', 'msgID' => $id->value()]);
        } catch (EppErrorException $e) {
            if ($e->getCode() === self::OBJECT_DOES_NOT_EXIST) {
                return;
            }

            if ($e->getCode() >= self::EPP_ERROR_CODE_MIN) {
                throw new AckRefused($e->getMessage(), $e->getCode(), $e);
            }

            throw $e;
        }
    }

    private function toRow(array $reply): array
    {
        foreach (self::DATE_FIELDS as $key) {
            if (empty($reply[$key])) {
                continue;
            }

            $reply[$key] = date('Y-m-d H:i:s', strtotime($reply[$key]));
        }

        $reply['class'] = 'domain';
        $reply['name'] = strtolower($reply['name'] ?? '');
        $reply['outgoing'] = false;
        if (isset($reply['request_client'])) {
            $reply['outgoing'] = $reply['request_client'] !== $this->tool->getRegistrar();
        }

        if (isset($reply['reID']) && empty($reply['request_client'])) {
            $reply['outgoing'] = $reply['reID'] !== $this->tool->getRegistrar();
        }

        return $reply;
    }
}
