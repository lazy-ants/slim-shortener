<?php

declare(strict_types=1);

namespace App\Tests;

use App\AppFactory;
use App\Shortener;
use App\SqliteLinkRepository;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;

final class ApiTest extends TestCase
{
    private \Slim\App $app;

    protected function setUp(): void
    {
        $shortener = new Shortener(
            new SqliteLinkRepository(new PDO('sqlite::memory:')),
            new FixedCodes(['abcd123']),
        );
        $this->app = AppFactory::create($shortener, 'http://sho.rt/');
    }

    private function post(array $body): \Psr\Http\Message\ResponseInterface
    {
        $req = (new ServerRequestFactory())->createServerRequest('POST', '/links')
            ->withParsedBody($body);

        return $this->app->handle($req);
    }

    public function testCreateReturns201WithShortUrl(): void
    {
        $res = $this->post(['url' => 'https://example.com/long/path']);
        $data = json_decode((string) $res->getBody(), true);

        self::assertSame(201, $res->getStatusCode());
        self::assertSame('http://sho.rt/abcd123', $data['short']);
    }

    public function testCreateRejectsInvalidUrlWith422(): void
    {
        $res = $this->post(['url' => 'nope']);
        self::assertSame(422, $res->getStatusCode());
        self::assertSame('application/json', $res->getHeaderLine('Content-Type'));
    }

    #[DataProvider('unreadableBodies')]
    public function testUnreadableBodyIsReportedAsSuch(string $contentType, string $body): void
    {
        $req = (new ServerRequestFactory())->createServerRequest('POST', '/links')
            ->withHeader('Content-Type', $contentType);
        $req->getBody()->write($body);

        $this->assertJsonError(400, 'body must be a JSON object sent as application/json', $this->app->handle($req));
    }

    /** @return iterable<string, array{string, string}> */
    public static function unreadableBodies(): iterable
    {
        yield 'malformed JSON' => ['application/json', '{"url": "https://example.com"'];
        yield 'JSON string' => ['application/json', '"https://example.com"'];
        yield 'plain text' => ['text/plain', 'https://example.com'];
    }

    public function testJsonBodyIsRead(): void
    {
        $req = (new ServerRequestFactory())->createServerRequest('POST', '/links')
            ->withHeader('Content-Type', 'application/json');
        $req->getBody()->write('{"url": "https://example.com"}');

        self::assertSame(201, $this->app->handle($req)->getStatusCode());
    }

    public function testUnknownPathIsAJsonErrorEvenForABrowser(): void
    {
        $req = (new ServerRequestFactory())->createServerRequest('GET', '/favicon.ico')
            ->withHeader('Accept', 'text/html');

        $this->assertJsonError(404, 'not found', $this->app->handle($req));
    }

    public function testWrongMethodIsAJsonError(): void
    {
        $res = $this->app->handle((new ServerRequestFactory())->createServerRequest('DELETE', '/links/abcd123'));

        $this->assertJsonError(405, 'method not allowed', $res);
        self::assertSame('GET', $res->getHeaderLine('Allow'));
    }

    public function testDatabaseFailureIsAJsonErrorWithoutDetails(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $this->app = AppFactory::create(
            new Shortener(new SqliteLinkRepository($pdo), new FixedCodes(['abcd123'])),
            'http://sho.rt',
        );
        $pdo->exec('PRAGMA query_only = ON');

        $log = ini_set('error_log', '/dev/null');
        try {
            $res = $this->post(['url' => 'https://example.com']);
        } finally {
            ini_set('error_log', (string) $log);
        }

        $this->assertJsonError(500, 'internal error', $res);
    }

    private function assertJsonError(int $status, string $message, \Psr\Http\Message\ResponseInterface $res): void
    {
        self::assertSame($status, $res->getStatusCode());
        self::assertSame('application/json', $res->getHeaderLine('Content-Type'));
        self::assertSame(['error' => $message], json_decode((string) $res->getBody(), true));
    }

    public function testRedirectAndStats(): void
    {
        $this->post(['url' => 'https://example.com/x']);

        $redirect = $this->app->handle((new ServerRequestFactory())->createServerRequest('GET', '/abcd123'));
        self::assertSame(302, $redirect->getStatusCode());
        self::assertSame('https://example.com/x', $redirect->getHeaderLine('Location'));

        $stats = $this->app->handle((new ServerRequestFactory())->createServerRequest('GET', '/links/abcd123'));
        self::assertSame(1, json_decode((string) $stats->getBody(), true)['hits']);
    }

    public function testHeadRedirectsWithoutCountingAHit(): void
    {
        $this->post(['url' => 'https://example.com/x']);

        $head = $this->app->handle((new ServerRequestFactory())->createServerRequest('HEAD', '/abcd123'));
        self::assertSame(302, $head->getStatusCode());
        self::assertSame('https://example.com/x', $head->getHeaderLine('Location'));

        $stats = $this->app->handle((new ServerRequestFactory())->createServerRequest('GET', '/links/abcd123'));
        self::assertSame(0, json_decode((string) $stats->getBody(), true)['hits']);
    }

    public function testUnknownCodeIs404(): void
    {
        $res = $this->app->handle((new ServerRequestFactory())->createServerRequest('GET', '/zzzz999'));
        self::assertSame(404, $res->getStatusCode());
    }
}
