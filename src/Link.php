<?php

declare(strict_types=1);

namespace App;

final class Link
{
    public function __construct(
        public readonly string $code,
        public readonly string $url,
        public readonly int $hits = 0,
    ) {
    }
}
