<?php

declare(strict_types=1);

/*
 * Any bytes read as the token of an address, a password or a resource asked for: a link opens only with its own token
 * and password, anything else is refused without an error, and a resource is refused with InvalidShareLink or kept as
 * it was given.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\ShareLinks\Exception\InvalidShareLink;
use Phil\ShareLinks\InMemoryDailySalts;
use Phil\ShareLinks\InMemoryShareLinkStore;
use Phil\ShareLinks\InMemoryVisitStore;
use Phil\ShareLinks\Refusal;
use Phil\ShareLinks\SharedResource;
use Phil\ShareLinks\ShareLinks;
use Phil\ShareLinks\TokenHasher;
use Phil\ShareLinks\Visitor;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$now = new DateTimeImmutable('2026-12-15T10:00:00Z');
$document = new SharedResource('document', '42');
$links = new ShareLinks(new InMemoryShareLinkStore(), new InMemoryVisitStore(), new InMemoryDailySalts(), new TokenHasher(str_repeat('k', 32)), passwordOptions: ['cost' => 4]);
$open = $links->create('open', 'Open', $document, 'owner', $now->modify('-1 hour'));
$locked = $links->create('locked', 'Locked', $document, 'owner', $now->modify('-1 hour'), password: 'opensesame');

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($links, $document, $now, $open, $locked): void {
    $opening = $links->open($input, $document, $now, visitor: new Visitor($input, $input));
    if ($opening->isGranted() !== ($input === $open->token)) {
        throw new LogicException('A token opened a link that is not its own.');
    }

    $guess = $links->open($locked->token, $document, $now, $input);
    if ($guess->isGranted() !== ('opensesame' === $input) || (!$guess->isGranted() && Refusal::WrongPassword !== $guess->refusal)) {
        throw new LogicException('A password opened a link that is not its own.');
    }

    try {
        $resource = new SharedResource('document', $input);
    } catch (InvalidShareLink) {
        return;
    }

    if ($resource->id !== $input || TokenHasher::isWellFormed($input) !== (1 === preg_match('/\A[A-Za-z0-9_-]{43}\z/', $input))) {
        throw new LogicException('A resource or a token does not read back as it was given.');
    }
    $links->open($open->token, $resource, $now);
});
