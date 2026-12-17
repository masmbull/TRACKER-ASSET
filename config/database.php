<?php

return [
    'default' => env('DB_CONNECTION', 'pgsql'),

    'connections' => [
        // Local development and the test suite run on SQLite. The defaults
        // (rollback journal, synchronous=FULL, no busy timeout) make every
        // write - a session update, an activity log row, an agent heartbeat -
        // take an exclusive lock that makes concurrent reads wait. Under the
        // agent fleet plus a browser that is exactly what "every page is slow"
        // looks like. WAL lets readers continue during a write, NORMAL is the
        // safe default for WAL, and a busy timeout turns a lock collision into
        // a short wait instead of an immediate "database is locked" error.
        // All three are overridable so a deployment can tune them.
        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DB_URL'),
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
            'journal_mode' => env('DB_SQLITE_JOURNAL_MODE', 'WAL'),
            'synchronous' => env('DB_SQLITE_SYNCHRONOUS', 'NORMAL'),
            'busy_timeout' => env('DB_SQLITE_BUSY_TIMEOUT', 5000),
        ],

        'pgsql' => [
            'driver' => 'pgsql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'tracker_asset'),
            'username' => env('DB_USERNAME', 'tracker'),
            'password' => env('DB_PASSWORD', 'secret'),
            'charset' => 'utf8',
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => 'prefer',
        ],
    ],

    'migrations' => [
        'table' => 'migrations',
    ],

    'redis' => [
        'client' => 'phpredis',
        'options' => [
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            'prefix' => env('REDIS_PREFIX', 'tracker-asset'),
        ],
        'default' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
        ],
        // Laravel ships two Redis connections - `default` and `cache` - and the
        // cache config resolves REDIS_CACHE_CONNECTION to `cache` by default.
        // Only `default` was declared here, so any deployment with
        // CACHE_STORE=redis died on "Redis connection [cache] not configured":
        // the store asked for a connection the file never defined. Local
        // development never saw it because it caches to file.
        'cache' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
        ],
    ],
];
