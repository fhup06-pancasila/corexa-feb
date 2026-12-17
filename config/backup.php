<?php

return [
    // Set MYSQLDUMP_BINARY to an absolute path when mysqldump is not in PATH.
    'mysqldump_binary' => env('MYSQLDUMP_BINARY', 'mysqldump'),
    'timeout_seconds' => (int) env('DATABASE_BACKUP_TIMEOUT', 600),
];
