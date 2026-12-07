<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../backend/vendor/autoload.php';
$app = require __DIR__.'/../../backend/bootstrap/app.php';
$kernel = $app->make(Kernel::class);

$queries = [];
$cookies = [];
$origin = 'http://127.0.0.1:5173';

function send(string $method, string $uri, array $body = []): array
{
    global $kernel, $cookies, $origin, $queries, $app;
    $queries = [];
    $server = ['HTTP_ACCEPT' => 'application/json', 'HTTP_ORIGIN' => $origin, 'HTTP_REFERER' => $origin.'/', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'];
    if (isset($cookies['XSRF-TOKEN'])) {
        $server['HTTP_X_XSRF_TOKEN'] = urldecode($cookies['XSRF-TOKEN']);
    }
    $request = Request::create($uri, $method, $body, $cookies, [], $server);
    $started = hrtime(true);
    $response = $kernel->handle($request);
    $elapsed = (hrtime(true) - $started) / 1e6;
    foreach ($response->headers->getCookies() as $cookie) {
        $cookies[$cookie->getName()] = $cookie->getValue();
    }
    $kernel->terminate($request, $response);
    $app['auth']->forgetGuards();

    return [$response->getStatusCode(), $elapsed, $queries];
}

$kernel->bootstrap();
DB::listen(function ($query) use (&$queries): void {
    $queries[] = [round($query->time, 1), preg_replace('/\s+/', ' ', substr($query->sql, 0, 140))];
});

$started = hrtime(true);
DB::connection()->getPdo();
printf("Conexión PostgreSQL nueva: %.0f ms\n", (hrtime(true) - $started) / 1e6);
$started = hrtime(true);
DB::select('select 1');
printf("Consulta trivial (1 ida y vuelta): %.0f ms\n\n", (hrtime(true) - $started) / 1e6);

$steps = [
    ['GET', '/sanctum/csrf-cookie'],
    ['POST', '/api/login', ['email' => getenv('MEASURE_EMAIL'), 'password' => getenv('MEASURE_PASSWORD')]],
    ['GET', '/api/me'],
    ['GET', '/api/campaigns?per_page=15'],
    ['GET', '/api/users?per_page=15'],
    ['GET', '/api/campaign-registrations?per_page=15'],
    ['GET', '/api/toys?per_page=15'],
    ['GET', '/api/dashboard'],
];
$verbose = in_array('-v', $argv, true);
foreach ($steps as $step) {
    [$status, $elapsed, $list] = send($step[0], $step[1], $step[2] ?? []);
    $sum = array_sum(array_column($list, 0));
    printf("%-42s HTTP %d  %6.0f ms  %3d consultas  %6.0f ms en SQL\n", $step[0].' '.$step[1], $status, $elapsed, count($list), $sum);
    if ($verbose) {
        foreach ($list as [$time, $sql]) {
            printf("      %6.1f  %s\n", $time, $sql);
        }
    }
}
