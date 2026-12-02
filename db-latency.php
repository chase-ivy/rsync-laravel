<?php
/**
 * Diagnostic for the CLIENT's machine (Windows + Herd + remote Supabase): how long one DB connection and one
 * query really take from there. Read-only (only `select 1`). Prints no password.
 *
 *   copy this file into the project root, then:   php db-latency.php
 *
 * What to look at:
 *   connect_ms         new connection + Laravel's `set time zone` / `set search_path` (paid on EVERY page request)
 *   query_native_ms    one `select 1` with Laravel's default native prepares (PQprepare + PQexecPrepared)
 *   query_emulated_ms  the same with PDO::ATTR_EMULATE_PREPARES = true (one round trip)
 *   host / port        5432 on db.<ref>.supabase.co = direct (IPv6-only on Supabase); 6543/5432 on *.pooler.supabase.com = Supavisor
 */
require __DIR__ . '/vendor/autoload.php';
$app = require __DIR__ . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$name = config('database.default');
$cfg = config("database.connections.$name");
$ms = fn ($t) => round((hrtime(true) - $t) / 1e6, 1);

printf("connection=%s driver=%s host=%s port=%s sslmode=%s php=%s opcache=%s\n", $name, $cfg['driver'], $cfg['host'] ?? '-', $cfg['port'] ?? '-',
    $cfg['sslmode'] ?? '-', PHP_VERSION, function_exists('opcache_get_status') && @opcache_get_status(false) ? 'on' : 'off/unknown (CLI)');
printf("dns_ms=%s\n", isset($cfg['host']) && $cfg['driver'] !== 'sqlite' ? (function () use ($cfg, $ms) { $t = hrtime(true); gethostbynamel($cfg['host']); return $ms($t); })() : '-');

for ($round = 1; $round <= 3; $round++) {
    DB::purge($name);
    $t = hrtime(true);
    $pdo = DB::connection($name)->getPdo();
    $connect = $ms($t);

    $native = [];
    for ($i = 0; $i < 5; $i++) {
        $t = hrtime(true);
        DB::connection($name)->select('select 1');
        $native[] = $ms($t);
    }
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
    $emulated = [];
    for ($i = 0; $i < 5; $i++) {
        $t = hrtime(true);
        DB::connection($name)->select('select 1');
        $emulated[] = $ms($t);
    }
    sort($native);
    sort($emulated);
    printf("round %d: connect_ms=%.1f query_native_ms(median)=%.1f query_emulated_ms(median)=%.1f\n", $round, $connect, $native[2], $emulated[2]);
}
printf("session driver=%s cache store=%s queue=%s debug=%s\n", config('session.driver'), config('cache.default'), config('queue.default'), var_export(config('app.debug'), true));
echo "A page with N queries costs roughly connect_ms + N x query_native_ms on this machine.\n";
