<?php

$expected = [
    'APP_ENV' => 'testing',
    'APP_CONFIG_CACHE' => 'bootstrap/cache/config.disposable.testing.php',
    'DB_CONNECTION' => 'pgsql',
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => '55432',
    'DB_DATABASE' => 'navidad_solidaria_disposable_test',
    'DB_USERNAME' => 'navidad_solidaria_test',
    'DB_SSLMODE' => 'disable',
];

foreach ($expected as $name => $value) {
    if (getenv($name) !== $value) {
        throw new RuntimeException("Unexpected disposable test setting: {$name}.");
    }
}

$backend = dirname(__DIR__, 2);
if (is_file($backend.'/'.$expected['APP_CONFIG_CACHE']) || (string) getenv('DB_URL') !== '') {
    throw new RuntimeException('Disposable tests require uncached configuration and an empty DB_URL.');
}

foreach (['DB_PASSWORD', 'APP_KEY', 'PERSONAL_DATA_HMAC_KEY', 'DELIVERY_AUTHORIZATION_HMAC_KEY'] as $name) {
    if (trim((string) getenv($name)) === '') {
        throw new RuntimeException("Missing disposable test setting: {$name}.");
    }
}

try {
    $pdo = new PDO(
        'pgsql:host=127.0.0.1;port=55432;dbname=navidad_solidaria_disposable_test;sslmode=disable;connect_timeout=5',
        $expected['DB_USERNAME'],
        getenv('DB_PASSWORD'),
    );
    $target = $pdo->query(
        'SELECT host(inet_server_addr()), inet_server_port()::text, current_database(), current_user',
    )->fetch(PDO::FETCH_NUM);
    unset($pdo);
} catch (PDOException) {
    throw new RuntimeException('Could not verify the disposable PostgreSQL connection.');
}

if ($target !== [$expected['DB_HOST'], $expected['DB_PORT'], $expected['DB_DATABASE'], $expected['DB_USERNAME']]) {
    throw new RuntimeException('Unexpected disposable PostgreSQL server identity.');
}

require $backend.'/vendor/autoload.php';
