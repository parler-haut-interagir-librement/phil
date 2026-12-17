<?php

declare(strict_types=1);

/*
 * Any bytes read as the password cookie of a link or as the readable prefix of its address: a cookie opens only what
 * was sealed for its own link, anything else gives no password and no error; a prefix is refused with
 * InvalidShareLink or reads back as it was given.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\ShareLinks\Exception\InvalidShareLink;
use Phil\ShareLinks\SharedResource;
use Phil\ShareLinks\ShareLink;
use Phil\ShareLinksBundle\Infrastructure\Http\LinkAddress;
use Phil\ShareLinksBundle\Infrastructure\Http\PasswordCookie;
use Symfony\Component\HttpFoundation\Request;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$cookies = new PasswordCookie(str_repeat('k', 32));
$link = new ShareLink('locked', 'Locked', new SharedResource('document', '42'), false, 'hash', 'owner', new DateTimeImmutable('2026-12-16T10:00:00Z'), null);
$other = new ShareLink('other', 'Other', new SharedResource('document', '42'), false, 'hash', 'owner', new DateTimeImmutable('2026-12-16T10:00:00Z'), null);
$token = str_repeat('A', 43);

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($cookies, $link, $other, $token): void {
    if (null !== $cookies->open(new Request(cookies: [PasswordCookie::NAME => $input]), $link)) {
        throw new LogicException('A cookie that was never sealed gave a password.');
    }

    $sealed = (string) $cookies->seal($link, $input, '/s/'.$token, true)->getValue();
    if ($input !== $cookies->open(new Request(cookies: [PasswordCookie::NAME => $sealed]), $link)
        || null !== $cookies->open(new Request(cookies: [PasswordCookie::NAME => $sealed]), $other)) {
        throw new LogicException('A sealed password did not open for its own link only.');
    }

    try {
        $address = LinkAddress::of($token, $input);
    } catch (InvalidShareLink) {
        return;
    }

    if (LinkAddress::tokenOf($address) !== $token || ('' !== $input && $address !== $input.'.'.$token)) {
        throw new LogicException('An address does not read back as it was given.');
    }
});
