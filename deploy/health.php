<?php

$port = getenv('PORT') ?: '10000';

if (!ctype_digit($port) || (int) $port < 1024 || (int) $port > 65535) {
    exit(1);
}

$context = stream_context_create([
    'http' => [
        'timeout' => 2,
        'follow_location' => 0,
    ],
]);
$response = @fopen('http://127.0.0.1:'.$port.'/up', 'rb', false, $context);

if ($response === false) {
    exit(1);
}

$status = stream_get_meta_data($response)['wrapper_data'][0] ?? '';
fclose($response);
exit(preg_match('/^HTTP\/\d(?:\.\d)? 200(?: |$)/', $status) === 1 ? 0 : 1);
