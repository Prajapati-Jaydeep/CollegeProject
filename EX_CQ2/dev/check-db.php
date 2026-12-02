<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../config/database.php';
try {
    // Static health query: no user input.
    db()->query('SELECT 1');
    echo "CQ2 database connection OK.\n";
} catch (RuntimeException $exception) {
    fwrite(STDERR, $exception->getMessage() . " Check MySQL, database import and settings.\n");
    exit(1);
}
