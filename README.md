# slim-shortener

[![CI](https://github.com/lazy-ants/slim-shortener/actions/workflows/ci.yml/badge.svg)](https://github.com/lazy-ants/slim-shortener/actions/workflows/ci.yml) [![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](LICENSE)

Minimal URL shortener API: PHP 8.2+, [Slim 4](https://www.slimframework.com/), SQLite, PHPUnit.

| Method | Path | Description |
|---|---|---|
| `POST` | `/links` | Body `{"url": "https://..."}` → `201 {"code","url","short"}`. Same URL returns the same code. |
| `GET` | `/{code}` | `302` redirect to the original URL, counts the hit. `HEAD` redirects without counting. |
| `GET` | `/links/{code}` | `{"code","url","hits"}` |

Only absolute `http`/`https` URLs up to 2048 characters are accepted (`422` otherwise).
Non-ASCII characters in the path, query or fragment are percent-encoded, as browsers do; a non-ASCII domain has to be
sent in its `xn--` form.

Every error is JSON, `{"error": "..."}`: `400` when the body is not a JSON object, `404` for an unknown code or path,
`405` for a wrong method, `500` when the database fails (the reason goes to the log, not to the client).

## Run

```bash
docker build -t slim-shortener .
docker run --rm -p 8080:8080 -v shortener-data:/data slim-shortener

curl -s -X POST localhost:8080/links -H 'Content-Type: application/json' \
     -d '{"url":"https://example.com/some/long/path"}'
```

Environment: `BASE_URL` (used in the `short` field), `DB_PATH` (SQLite file).

## Test

```bash
composer install
composer test
```

Codes are 7 random base62 characters; on a collision the service retries up to 5 times.

## License

MIT © Lazy Ants
