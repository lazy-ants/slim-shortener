<?php

declare(strict_types=1);

namespace App;

final class Shortener
{
    private const MAX_ATTEMPTS = 5;

    public function __construct(
        private readonly LinkRepository $links,
        private readonly CodeGenerator $codes,
    ) {
    }

    /** Returns the existing link for a URL or creates a new one. */
    public function shorten(string $url): Link
    {
        $url = trim($url);
        if (!self::isValidUrl($url)) {
            throw new \InvalidArgumentException('url must be a valid http(s) URL');
        }

        $existing = $this->links->findByUrl($url);
        if ($existing !== null) {
            return $existing;
        }

        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            $link = new Link($this->codes->generate(), $url);
            try {
                $this->links->save($link);

                return $link;
            } catch (\RuntimeException) {
                // Code collision (or a concurrent insert of the same URL): retry.
                $existing = $this->links->findByUrl($url);
                if ($existing !== null) {
                    return $existing;
                }
            }
        }

        throw new \RuntimeException('Could not allocate a unique code');
    }

    /** Resolves a code and records the hit. */
    public function resolve(string $code): ?Link
    {
        $link = $this->links->findByCode($code);
        if ($link === null) {
            return null;
        }
        $this->links->incrementHits($code);

        return new Link($link->code, $link->url, $link->hits + 1);
    }

    public function stats(string $code): ?Link
    {
        return $this->links->findByCode($code);
    }

    private static function isValidUrl(string $url): bool
    {
        if (strlen($url) > 2048 || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
    }
}
