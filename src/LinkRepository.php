<?php

declare(strict_types=1);

namespace App;

interface LinkRepository
{
    public function findByCode(string $code): ?Link;

    public function findByUrl(string $url): ?Link;

    /** @throws LinkConflict when the code or the URL is already stored */
    public function save(Link $link): void;

    public function incrementHits(string $code): void;
}
