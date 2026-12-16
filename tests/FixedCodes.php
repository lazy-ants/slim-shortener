<?php

declare(strict_types=1);

namespace App\Tests;

use App\CodeGenerator;

/** Returns the given codes in order, repeating the last one forever. */
final class FixedCodes implements CodeGenerator
{
    private int $i = 0;

    /** @param non-empty-list<string> $codes */
    public function __construct(private readonly array $codes)
    {
    }

    public function generate(): string
    {
        return $this->codes[min($this->i++, count($this->codes) - 1)];
    }
}
