<?php

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Cron-triggered queue drain. Hit by an external cron (SiteGround Site Tools)
// every minute. The query-param token must match CRON_TOKEN in .env or the
// endpoint silently 404s. Bounded by --max-time so it always exits before the
// next tick.
Route::get('/cron/queue/run', function (Request $request) {
    $expected = (string) config('cron.token', '');
    $given = (string) $request->query('token', '');

    if ($expected === '' || ! hash_equals($expected, $given)) {
        abort(404);
    }

    Artisan::call('queue:work', [
        '--stop-when-empty' => true,
        '--max-time' => 25,
        '--tries' => 5,
    ]);

    return new JsonResponse([
        'status' => 'ok',
        'output' => Artisan::output(),
    ]);
});
