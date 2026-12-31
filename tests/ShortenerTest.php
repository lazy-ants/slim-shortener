<?php

declare(strict_types=1);

namespace App\Tests;

use App\RandomCodeGenerator;
use App\Shortener;
use App\SqliteLinkRepository;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ShortenerTest extends TestCase
{
    private function shortener(array $codes = ['abc1234']): Shortener
    {
        return new Shortener(new SqliteLinkRepository(new PDO('sqlite::memory:')), new FixedCodes($codes));
    }

    public function testShortenCreatesLinkAndIsIdempotentPerUrl(): void
    {
        $s = $this->shortener(['aaaa111', 'bbbb222']);
        $first = $s->shorten('https://example.com/page');
        $second = $s->shorten('https://example.com/page');

        self::assertSame('aaaa111', $first->code);
        self::assertSame($first->code, $second->code);
    }

    public function testNonAsciiUrlIsStoredPercentEncoded(): void
    {
        $s = $this->shortener(['aaaa111', 'bbbb222']);
        $encoded = 'https://example.com/caf%C3%A9?q=%D1%8F&p=100%25#%C3%BC';
        $link = $s->shorten('https://example.com/café?q=я&p=100%25#ü');

        self::assertSame($encoded, $link->url);
        self::assertSame($link->code, $s->shorten($encoded)->code);
    }

    public function testCollisionIsRetriedWithNextCode(): void
    {
        $s = $this->shortener(['same123', 'same123', 'next456']);
        $a = $s->shorten('https://a.test');
        $b = $s->shorten('https://b.test');

        self::assertSame('same123', $a->code);
        self::assertSame('next456', $b->code);
    }

    public function testGivesUpWhenEveryCodeCollides(): void
    {
        $s = $this->shortener(['same123']);
        $s->shorten('https://a.test');

        $this->expectException(\RuntimeException::class);
        $s->shorten('https://b.test');
    }

    public function testDatabaseFailureIsNotTakenForACollision(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $s = new Shortener(new SqliteLinkRepository($pdo), new FixedCodes(['abc1234']));
        $pdo->exec('PRAGMA query_only = ON');

        $this->expectException(\PDOException::class);
        $this->expectExceptionMessage('readonly');
        $s->shorten('https://example.com');
    }

    #[DataProvider('invalidUrls')]
    public function testRejectsInvalidUrls(string $url): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->shortener()->shorten($url);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidUrls(): iterable
    {
        yield 'empty' => [''];
        yield 'no scheme' => ['example.com'];
        yield 'ftp' => ['ftp://example.com/file'];
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'non-ASCII host' => ['https://пример.test/'];
        yield 'too long once encoded' => ['https://example.com/' . str_repeat('я', 400)];
        yield 'too long' => ['https://example.com/' . str_repeat('a', 2100)];
    }

    public function testResolveCountsHits(): void
    {
        $s = $this->shortener();
        $link = $s->shorten('https://example.com');

        self::assertSame(1, $s->resolve($link->code)?->hits);
        self::assertSame(2, $s->resolve($link->code)?->hits);
        self::assertSame(2, $s->stats($link->code)?->hits);
        self::assertNull($s->resolve('missing1'));
    }

    public function testRandomGeneratorLengthAndAlphabet(): void
    {
        $code = (new RandomCodeGenerator(9))->generate();
        self::assertMatchesRegularExpression('/^[0-9A-Za-z]{9}$/', $code);

        $this->expectException(\InvalidArgumentException::class);
        new RandomCodeGenerator(3);
    }
}
