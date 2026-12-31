<?php

declare(strict_types=1);

namespace App;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\App;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Exception\HttpNotFoundException;
use Slim\Factory\AppFactory as SlimFactory;

final class AppFactory
{
    public static function create(Shortener $shortener, string $baseUrl): App
    {
        $app = SlimFactory::create();
        $app->addBodyParsingMiddleware();

        $json = static function (Response $res, array $data, int $status = 200): Response {
            $res->getBody()->write((string) json_encode($data, JSON_UNESCAPED_SLASHES));

            return $res->withStatus($status)->withHeader('Content-Type', 'application/json');
        };

        $app->post('/links', static function (Request $req, Response $res) use ($shortener, $baseUrl, $json) {
            $body = $req->getParsedBody();
            if (!is_array($body)) {
                return $json($res, ['error' => 'body must be a JSON object sent as application/json'], 400);
            }
            $url = is_string($body['url'] ?? null) ? $body['url'] : '';
            try {
                $link = $shortener->shorten($url);
            } catch (\InvalidArgumentException $e) {
                return $json($res, ['error' => $e->getMessage()], 422);
            }

            return $json($res, [
                'code' => $link->code,
                'url' => $link->url,
                'short' => rtrim($baseUrl, '/') . '/' . $link->code,
            ], 201);
        });

        $app->get('/links/{code}', static function (Request $req, Response $res, array $args) use ($shortener, $json) {
            $link = $shortener->stats($args['code']);

            return $link === null
                ? $json($res, ['error' => 'not found'], 404)
                : $json($res, ['code' => $link->code, 'url' => $link->url, 'hits' => $link->hits]);
        });

        $app->get('/{code:[0-9A-Za-z]{4,}}', static function (Request $req, Response $res, array $args) use ($shortener, $json) {
            // Slim sends HEAD here too. Link checkers and previews use it, and nobody follows
            // the link, so it must not count as a hit.
            $link = $req->getMethod() === 'HEAD'
                ? $shortener->stats($args['code'])
                : $shortener->resolve($args['code']);

            return $link === null
                ? $json($res, ['error' => 'not found'], 404)
                : $res->withStatus(302)->withHeader('Location', $link->url);
        });

        // Slim renders its own errors as HTML by default; clients of this API expect {"error": ...}.
        $errors = $app->addErrorMiddleware(false, true, true)->getDefaultErrorHandler();
        $errors->registerErrorRenderer('application/json', static fn (\Throwable $e): string => (string) json_encode([
            'error' => match (true) {
                $e instanceof HttpNotFoundException => 'not found',
                $e instanceof HttpMethodNotAllowedException => 'method not allowed',
                default => 'internal error',
            },
        ]));
        $errors->forceContentType('application/json');

        return $app;
    }
}
