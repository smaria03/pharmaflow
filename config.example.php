<?php
// Copy to config.local.php (git-ignored) and fill in. Never commit real credentials.
return [
    'env'      => 'dev',                                  // 'dev' or 'prod' (prod: display_errors off)
    'base_url' => 'http://localhost:8000',                // FEUP: https://<host>/~<user>/pharmaflow/public
    'db' => [
        'dsn'      => 'pgsql:host=localhost;port=5432;dbname=pharmaflow',
        'user'     => 'postgres',
        'password' => '',
    ],
    'test_db_dsn' => 'pgsql:host=localhost;port=5432;dbname=pharmaflow_test',

    // A3 integration with MedAsset (docs/INTEGRATION_SPEC.md, ADR-019). Keys are exchanged privately, never committed.
    'api' => [
        // keys PharmaFlow issues to other apps for its REST API (E3); at least 32 characters, e.g. bin2hex(random_bytes(24))
        'inbound_keys' => [
            'medasset' => '',
        ],
    ],
    // PharmaFlow as MedAsset's client (E1: F1, F3; E2: F4 fault reports, same key). Locally: the stub (tests/stub/medasset.php, started by Playwright)
    // with 'base_url' => 'http://127.0.0.1:8090/api/v1', 'api_key' => 'stub-key-for-tests-0123456789abcdef'.
    // FEUP: https://gnomo.fe.up.pt/~up202400750/medasset/api/v1 and the key Iara issued (never committed).
    'medasset' => [
        'base_url'   => '',
        'api_key'    => '',
        'timeout_ms' => 3000,   // INTEGRATION_SPEC 4.5: callers give up after 3 s
    ],
];

