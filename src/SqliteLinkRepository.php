<?php

declare(strict_types=1);

namespace App;

use PDO;

final class SqliteLinkRepository implements LinkRepository
{
    /** SQLite's primary result code for a violated UNIQUE or PRIMARY KEY constraint. */
    private const SQLITE_CONSTRAINT = 19;

    public function __construct(private readonly PDO $pdo)
    {
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS links (
                code TEXT PRIMARY KEY,
                url  TEXT NOT NULL UNIQUE,
                hits INTEGER NOT NULL DEFAULT 0
            )'
        );
    }

    public function findByCode(string $code): ?Link
    {
        return $this->fetch('SELECT code, url, hits FROM links WHERE code = :v', $code);
    }

    public function findByUrl(string $url): ?Link
    {
        return $this->fetch('SELECT code, url, hits FROM links WHERE url = :v', $url);
    }

    public function save(Link $link): void
    {
        try {
            $stmt = $this->pdo->prepare('INSERT INTO links (code, url, hits) VALUES (:c, :u, :h)');
            $stmt->execute(['c' => $link->code, 'u' => $link->url, 'h' => $link->hits]);
        } catch (\PDOException $e) {
            // A locked, read-only or full database is not a conflict: another code would not help.
            if (($e->errorInfo[1] ?? null) !== self::SQLITE_CONSTRAINT) {
                throw $e;
            }

            throw new LinkConflict('Code or URL already exists', 0, $e);
        }
    }

    public function incrementHits(string $code): void
    {
        $stmt = $this->pdo->prepare('UPDATE links SET hits = hits + 1 WHERE code = :c');
        $stmt->execute(['c' => $code]);
    }

    private function fetch(string $sql, string $value): ?Link
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute(['v' => $value]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : new Link($row['code'], $row['url'], (int) $row['hits']);
    }
}
