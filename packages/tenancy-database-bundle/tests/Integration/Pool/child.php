<?php

declare(strict_types=1);

/*
 * One process of the pool: boots the application, then hands each message of its share to the bus as a child of
 * `messenger:consume --concurrency` does — received, consumed by a worker, stamped with its tenant or not — without
 * resetting the services between them, as `--no-reset` runs. Prints the outcome of each message, as JSON.
 */

use Phil\TenancyBundle\Infrastructure\Messenger\TenantStamp;
use Phil\TenancyDatabaseBundle\Tests\Integration\Pool\PoolKernel;
use Phil\TenancyDatabaseBundle\Tests\Integration\Pool\RecordWrite;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ConsumedByWorkerStamp;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;

$root = dirname(__DIR__, 5);
require (is_file($root.'/vendor/autoload.php') ? $root : dirname(__DIR__, 3)).'/vendor/autoload.php';

$kernel = new PoolKernel('test', false);
$kernel->boot();
$container = $kernel->getContainer()->get('test.service_container');
$bus = $container instanceof ContainerInterface ? $container->get(MessageBusInterface::class) : null;

if (!$bus instanceof MessageBusInterface) {
    throw new LogicException('The test container gives no message bus.');
}

/** @var list<array{label: string, tenant: ?string, leaveOpen?: bool, fail?: bool, enter?: ?string}> $share */
$share = json_decode($argv[1] ?? '[]', true, 4, \JSON_THROW_ON_ERROR);
$outcomes = [];

foreach ($share as $message) {
    $stamps = [new ReceivedStamp('async'), new ConsumedByWorkerStamp()];

    if (null !== $message['tenant']) {
        $stamps[] = new TenantStamp($message['tenant']);
    }

    try {
        $bus->dispatch(new Envelope(new RecordWrite($message['label'], $message['leaveOpen'] ?? false, $message['fail'] ?? false, $message['enter'] ?? null), $stamps));
        $outcomes[$message['label']] = 'handled';
    } catch (Throwable $throwable) {
        $outcomes[$message['label']] = 'failed: '.($throwable->getPrevious() ?? $throwable)->getMessage();
    }
}

echo json_encode($outcomes, \JSON_THROW_ON_ERROR);
