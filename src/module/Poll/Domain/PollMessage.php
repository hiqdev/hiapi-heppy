<?php

namespace hiapi\heppy\module\Poll\Domain;

final class PollMessage
{
    private function __construct(
        private readonly MessageId $id,
        private readonly array $row,
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(MessageId::fromString((string) ($row['id'] ?? '')), $row);
    }

    public function id(): MessageId
    {
        return $this->id;
    }

    public function message(): string
    {
        return (string) ($this->row['message'] ?? '');
    }

    public function toArray(): array
    {
        return $this->row;
    }
}
