<?php

declare(strict_types=1);

/*
 * One of the two people of ServerRepositoryTestCase: connects, waits for the barrier, saves, and says how it went.
 */

use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Phil\MenuBuilderUi\Domain\Exception\MenuConflict;
use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\OutlineEntry;
use Phil\MenuBuilderUi\Infrastructure\Doctrine\DoctrineOutlineRepository;
use Phil\MenuBuilderUi\Tests\Unit\Infrastructure\RepositoryTestCase;

$package = dirname(__DIR__, 2);
$monorepo = dirname($package, 2);
require (is_file($monorepo.'/vendor/autoload.php') ? $monorepo : $package).'/vendor/autoload.php';

/** @var list<string> $argv */
[, $url, $revision, $key, $barrier] = $argv;
$configuration = ORMSetup::createAttributeMetadataConfig([$package.'/src/Domain/Model'], true);
$configuration->enableNativeLazyObjects(true);
$outlines = new DoctrineOutlineRepository(new EntityManager(RepositoryTestCase::connect($url), $configuration));
$outlines->find('main');
echo "ready\n";

for ($wait = 0; !is_file($barrier) && $wait < 20_000; ++$wait) {
    usleep(500);
}

try {
    echo 'saved '.$outlines->write('main', MenuOutline::of(OutlineEntry::of($key, ['en' => $key])), (int) $revision, new DateTimeImmutable());
} catch (MenuConflict) {
    echo 'conflict';
}
