<?php

namespace hiapi\heppy\module\Poll\Domain;

final class UnsupportedPoll
{
    private const EXACT_MESSAGES = [
        'Unused Objects Policy',
        'Unused objects policy',
    ];

    private const CONTAINED_MESSAGES = [
        'M024: The maintenance window Registry Scheduled Maintenance',
        'M027: The domain',
        'DOMAIN_RENEWAL_SUCCESSFUL',
        'Auto Renew Notice',
        'Registry initiated update of domain',
    ];

    public function isSatisfiedBy(PollMessage $poll): bool
    {
        $message = $poll->message();
        if (in_array($message, self::EXACT_MESSAGES, true)) {
            return true;
        }

        foreach (self::CONTAINED_MESSAGES as $contained) {
            if (str_contains($message, $contained)) {
                return true;
            }
        }

        return false;
    }
}
