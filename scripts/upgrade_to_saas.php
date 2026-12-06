<?php
declare(strict_types=1);

/** Idempotent single-workspace team/role upgrade. Run from the project root. */
require __DIR__ . '/../src/helpers.php';
require __DIR__ . '/../src/DB.php';
require __DIR__ . '/../src/Installer.php';
$config = require __DIR__ . '/../config.php';
App\DB::init($config['db']);
App\Installer::run($config);
echo "Team and access schema is ready. Existing accounts were kept; the primary administrator owns the workspace.\n";
