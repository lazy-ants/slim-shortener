<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use App\AppFactory;
use App\RandomCodeGenerator;
use App\Shortener;
use App\SqliteLinkRepository;

$dbPath = getenv('DB_PATH') ?: __DIR__ . '/../var/links.sqlite';
$baseUrl = getenv('BASE_URL') ?: 'http://localhost:8080';

$shortener = new Shortener(
    new SqliteLinkRepository(new PDO('sqlite:' . $dbPath)),
    new RandomCodeGenerator(),
);

AppFactory::create($shortener, $baseUrl)->run();
