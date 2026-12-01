<?php

declare(strict_types=1);

namespace App\Model;

final class Dormitory
{
    public function __construct(
        private readonly int $id,
        private readonly string $code,
        private readonly string $name,
        private readonly string $campus,
        private readonly string $address,
        private readonly string $description,
    ) {
    }

    public function id(): int
    {
        return $this->id;
    }

    public function code(): string
    {
        return $this->code;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function campus(): string
    {
        return $this->campus;
    }

    public function address(): string
    {
        return $this->address;
    }

    public function description(): string
    {
        return $this->description;
    }

    public function displayLabel(): string
    {
        return sprintf('%s %s (%s)', $this->code, $this->name, $this->address);
    }
}
