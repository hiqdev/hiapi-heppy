<?php

namespace hiapi\heppy\module\Poll\Domain;

use InvalidArgumentException;

final class MessageId
{
    private function __construct(private readonly string $value)
    {
    }

    public static function fromString(string $value): self
    {
        if ($value === '') {
            throw new InvalidArgumentException('msgID could not be empty');
        }

        return new self($value);
    }

    public function value(): string
    {
        return $this->value;
    }
}
