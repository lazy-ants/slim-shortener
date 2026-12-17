<?php

declare(strict_types=1);

namespace App\Tests;

use App\AppFactory;
use App\Shortener;
use App\SqliteLinkRepository;
use PDO;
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
