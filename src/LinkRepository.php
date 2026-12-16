<?php

declare(strict_types=1);

namespace App;

interface LinkRepository
{
    public function findByCode(string $code): ?Link;

    public function findByUrl(string $url): ?Link;

    /** @throws \RuntimeException when the code is already taken */
    public function save(Link $link): void;

    public function incrementHits(string $code): void;
}
