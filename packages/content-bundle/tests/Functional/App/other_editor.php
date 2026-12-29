<?php

declare(strict_types=1);

/*
 * Another editor's request, in a process of its own: it holds the only news of the database, says so, retitles its
 * French draft a moment later, then commits. Argument: the URL of the database.
 */

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;

$root = dirname(__DIR__, 3);
$monorepo = dirname($root, 2);
require (is_file($monorepo.'/vendor/autoload.php') ? $monorepo : $root).'/vendor/autoload.php';

/** @var list<string> $argv */
[, $url] = $argv;
$connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql'])->parse($url));
$connection->beginTransaction();
$connection->fetchOne('SELECT 1 FROM test_news FOR UPDATE');
echo "held\n";
usleep(700_000);
$connection->executeStatement("UPDATE test_news_dimension SET excerpt_title = 'Saved meanwhile' WHERE locale_key = 'fr' AND version = 2");
$connection->commit();
