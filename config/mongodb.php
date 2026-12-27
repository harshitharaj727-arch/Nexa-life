<?php
declare(strict_types=1);

$autoload = dirname(__DIR__) . '/vendor/autoload.php';
if (!is_file($autoload)) {
    throw new RuntimeException('MongoDB PHP library is not installed. Run Composer in the project directory.');
}

require_once $autoload;

if (!extension_loaded('mongodb')) {
    throw new RuntimeException('The PHP mongodb extension is not loaded.');
}

$uri = getenv('MONGODB_URI') ?: '';
if ($uri === '') {
    $host = getenv('MONGODB_HOST') ?: '127.0.0.1';
    $port = getenv('MONGODB_PORT') ?: '27017';
    $database = getenv('MONGODB_DATABASE') ?: 'nexalife';
    $username = getenv('MONGODB_USERNAME') ?: '';
    $password = getenv('MONGODB_PASSWORD') ?: '';
    $authDatabase = getenv('MONGODB_AUTH_DATABASE') ?: $database;

    if ($username === '' || $password === '') {
        throw new RuntimeException('Set MONGODB_USERNAME and MONGODB_PASSWORD (or MONGODB_URI).');
    }

    $uri = sprintf(
        'mongodb://%s:%s@%s:%s/%s?authSource=%s',
        rawurlencode($username),
        rawurlencode($password),
        $host,
        $port,
        rawurlencode($database),
        rawurlencode($authDatabase)
    );
}

$mongoClient = new MongoDB\Client($uri);
$mongoDatabaseName = getenv('MONGODB_DATABASE') ?: 'nexalife';
$mongoDatabase = $mongoClient->selectDatabase($mongoDatabaseName);
