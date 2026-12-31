<?php

declare(strict_types=1);

/*
 * Migrates in a process of its own: migrate.php {database} {project root} {start file}
 * Waits for the start file, so that several processes begin together. Prints the applied files as JSON.
 */

use JardisSupport\Migration\Migration;
use JardisSupport\Migration\Tests\Support\TestDatabase;

require_once dirname(__DIR__) . '/bootstrap.php';

[, $name, $root, $startFile] = $argv;
$pdo = (new TestDatabase($name, $root . '/test.sqlite'))->connect();
$migration = new Migration($root, $pdo, false, static function (string $line): void {
}, 30);
while (!file_exists($startFile)) {
    usleep(1000);
    clearstatcache();
}
echo json_encode($migration->run()->applied, JSON_THROW_ON_ERROR);
