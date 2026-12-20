<?php
// LAB ONLY. Sends N payment requests for the same order at the SAME moment to YOUR OWN app and counts the answers.
// Usage (in campusmarket-api):  php lab/parallel_pay.php <bearer-token> <order-id> [count=10]
//
// How it works: this script starts N separate PHP processes. Each one boots Laravel, waits for the same start
// time, then sends one payment request through Laravel's HTTP kernel to the REAL MySQL database. No web server is
// needed, so it works on Windows (php artisan serve cannot run requests in parallel there).
//
// Keep count at 10 or less: the pay route allows 10 requests per minute per user (429 above that).
// Old code: several 200 answers and a wrong balance.   Fixed code (Chapter 6): exactly one 200, the rest 409.
// It uses the route /api/orders/{id}/pay of Chapter 6. (From Chapter 7 the pay route accepts the browser session only.)

if (in_array('--child', $argv, true)) {
    // ---- child process: send one request at the agreed moment ----
    [, , $token, $orderId, $startAt] = $argv;

    require __DIR__ . '/../vendor/autoload.php';
    $app = require __DIR__ . '/../bootstrap/app.php';
    $kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);

    while (microtime(true) < (float) $startAt) {
        // busy wait: all children leave this loop within a few milliseconds of each other
    }

    $request = Illuminate\Http\Request::create("/api/orders/{$orderId}/pay", 'POST', [], [], [], [
        'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
        'HTTP_ACCEPT'        => 'application/json',
    ]);
    echo $kernel->handle($request)->getStatusCode();
    exit(0);
}

if ($argc < 3) {
    fwrite(STDERR, "Usage: php lab/parallel_pay.php <token> <order-id> [count]\n");
    exit(1);
}

[, $token, $orderId] = $argv;
$count = max(2, min(10, (int) ($argv[3] ?? 10)));

// Safety: lab only, and only on a development machine.
require __DIR__ . '/../vendor/autoload.php';
$probe = require __DIR__ . '/../bootstrap/app.php';
$probe->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! $probe->environment('local')) {
    fwrite(STDERR, "Refusing: this lab script only runs when APP_ENV=local.\n");
    exit(1);
}

$startAt = microtime(true) + 3.0;   // enough time for every child to boot Laravel
$procs = [];
for ($i = 0; $i < $count; $i++) {
    $pipes = [];
    $proc = proc_open(
        [PHP_BINARY, __FILE__, '--child', $token, (string) (int) $orderId, (string) $startAt],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes
    );
    $procs[] = [$proc, $pipes];
}

$tally = [];
foreach ($procs as [$proc, $pipes]) {
    $out = trim(stream_get_contents($pipes[1]));
    $err = trim(stream_get_contents($pipes[2]));
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    $code = $out !== '' ? $out : 'error';
    $tally[$code] = ($tally[$code] ?? 0) + 1;
    if ($out === '' && $err !== '') {
        fwrite(STDERR, substr($err, 0, 300) . "\n");
    }
}

ksort($tally);
echo "Answers to $count simultaneous requests:\n";
foreach ($tally as $code => $n) {
    echo "  HTTP $code : $n\n";
}
echo "Now look at the buyer's wallet balance and at the wallet_transactions table in phpMyAdmin.\n";
