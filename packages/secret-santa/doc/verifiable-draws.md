# Verifiable draws

An organizer who draws in secret could draw again until the result suits them. A seeded draw lets everybody check
afterwards that the organizer drew once, from a seed fixed before the draw.

## Before the draw

```php
use Phil\SecretSanta\DrawSeed;

$seed = DrawSeed::generate();              // 32 bytes from the system's secure source
$store->keepSecret($exchangeId, $seed->hex());

$announcement = [
    'commitment' => $seed->commitment(),   // SHA-256 of the seed, safe to publish
    'participants' => $participantIds,
    'rules' => new JsonCodec()->encodeConstraints($rules),
];
```

The organizer publishes the commitment together with the participants and the rules: a seed fixed alone would still
let them change the list until the draw suited them.

## The draw

```php
$draw = new Drawer()->drawWithSeed($participantIds, $seed, $rules);
```

The participants are sorted before drawing, and the seed drives `Random\Engine\Xoshiro256StarStar`, whose sequence
PHP keeps the same on every platform and version: the same seed, participants, rules and policy give the same draw on
every server.

## After the gifts

Once the gifts are given, the organizer reveals the seed. Anybody then checks:

```php
$revealed = DrawSeed::fromHex($publishedSeed);

$revealed->matches($announcement['commitment']);   // the seed is the one committed to, compared in constant time
$again = new Drawer()->drawWithSeed($announcement['participants'], $revealed, $rules);
// $again holds the same gifts as the draw everybody received
```

## Keeping the seed secret

Whoever holds the seed before the reveal can compute every gift. Store it as secretly as the draw itself, and reveal it
only when the surprise no longer matters. `DrawSeed` marks its bytes `#[SensitiveParameter]` and dumps only its
commitment, so a stack trace or a `var_dump()` never shows it.

A repair after the draw — a withdrawal, a late arrival — uses its own randomness and is not part of the seeded draw:
the check above verifies the original draw, and the application keeps the list of repairs it made.
