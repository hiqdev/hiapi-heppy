<?php
/**
 * hiAPI hEPPy plugin
 *
 * @link      https://github.com/hiqdev/hiapi-heppy
 * @package   hiapi-heppy
 * @license   BSD-3-Clause
 * @copyright Copyright (c) 2017, HiQDev (http://hiqdev.com/)
 */


namespace hiapi\heppy\module\Poll;

use hiapi\heppy\module\Poll\Application\PollDiscarder;
use hiapi\heppy\module\Poll\Application\PollReceiver;
use hiapi\heppy\module\Poll\Domain\PollMessage;
use hiapi\heppy\module\Poll\Domain\UnsupportedPoll;
use hiapi\heppy\module\Poll\Infrastructure\EppPollQueue;
use hiapi\heppy\modules\AbstractModule;

class PollModule extends AbstractModule
{
    private const MAX_POLLS_PER_RUN = 10;

    public function pollsGetNew(array $jrow = []): array
    {
        $receiver = new PollReceiver(new EppPollQueue($this->tool), $this->tool->getLogger());

        return $this->toRows($receiver->receive(self::MAX_POLLS_PER_RUN));
    }

    public function pollsDeleteUnsupported(array $jrow = []): array
    {
        $discarder = new PollDiscarder(new EppPollQueue($this->tool), new UnsupportedPoll());

        return $this->toRows($discarder->discardLeadingUnsupported());
    }

    /**
     * @param PollMessage[] $polls
     */
    private function toRows(array $polls): array
    {
        return array_map(static fn (PollMessage $poll): array => $poll->toArray(), $polls);
    }
}
