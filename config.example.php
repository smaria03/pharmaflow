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
];
