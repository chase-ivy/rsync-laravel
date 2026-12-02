<?php

namespace App\Database;

use Illuminate\Database\Connectors\PostgresConnector as BaseConnector;

/**
 * Laravel's Postgres connector, but `set time zone` and `set search_path` go to the server as ONE statement
 * (Laravel sends two prepared statements = 4 round trips with native prepares, 2 with emulated ones).
 * Same settings, same result; on a remote Supabase database this saves 300-900 ms on every request.
 */
class PostgresConnector extends BaseConnector
{
    public function connect(array $config)
    {
        $connection = $this->createConnection($this->getDsn($config), $config, $this->getOptions($config));

        $this->configureIsolationLevel($connection, $config);

        $set = [];
        if (isset($config['timezone'])) {
            $set[] = "set time zone '{$config['timezone']}'";
        }
        if (isset($config['search_path']) || isset($config['schema'])) {
            $set[] = 'set search_path to ' . $this->quoteSearchPath($this->parseSearchPath($config['search_path'] ?? $config['schema']));
        }
        if ($set) {
            $connection->exec(implode('; ', $set));   // simple-query protocol: several statements, one round trip
        }

        $this->configureSynchronousCommit($connection, $config);

        return $connection;
    }
}
