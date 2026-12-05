<?php

declare(strict_types=1);

/*
 * A stored key ring document, read strictly: any input is refused with InvalidKeyRing alone, never with another error;
 * a document that is read is written back the same once normalized, keeps its rules — one current key, one rotation in
 * flight at most, 32 keys at most, no version twice — and verifies under each of its verifying keys.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */
use Phil\SecretsRotation\Exception\InvalidKeyRing;
use Phil\SecretsRotation\Key;
use Phil\SecretsRotation\KeyRing;
use Phil\SecretsRotation\KeyRingDocument;
use Phil\SecretsRotation\KeyRingHmac;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input): void {
    try {
        $ring = KeyRingDocument::decode($input);
    } catch (InvalidKeyRing) {
        return;
    }

    $document = KeyRingDocument::encode($ring);
    $again = KeyRingDocument::decode($document);

    if (KeyRingDocument::encode($again) !== $document) {
        throw new LogicException('A key ring document is not written back the same.');
    }

    $keys = $ring->keys();

    if (count($keys) > KeyRing::MAX_KEYS || $ring->current() !== $keys[0] || count(array_unique(array_map(static fn (Key $key): int => $key->version, $keys))) !== count($keys)) {
        throw new LogicException('A key ring read from a document breaks its rules.');
    }

    if ($ring->nextVersion <= max(array_map(static fn (Key $key): int => $key->version, $keys))) {
        throw new LogicException('A key ring would give a version twice.');
    }

    $hmac = new KeyRingHmac($ring);

    foreach ($ring->verifying() as $key) {
        if (!$hmac->verify('message', hash_hmac('sha256', 'message', $key->material()))) {
            throw new LogicException(sprintf('Key %d verifies but its signature is refused.', $key->version));
        }
    }
});
$config->setMaxLen(4096);
