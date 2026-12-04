# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a network: the service on the in-memory store, and the
same store contract on the in-memory store and on the DBAL store over SQLite in memory, with the races of an acceptance
played by triggers. In the monorepo, Infection holds the package at 100 % of covered mutants.

The fuzz target `email-address`, under `tests/Fuzz`, gives the address reader any bytes: it reads an address that reads
back to itself, or refuses it with `InvalidInvitation`, never anything else. The benchmark `InvitationsBench` measures an
address read, a link opened and a shared link accepted.

## Testing code that invites

Build `Invitations` on an `InMemoryInvitationStore` with Symfony's `MockClock`, and move the clock to cross an expiry or
a quota window:

```php
$clock = new MockClock('2026-12-01 10:00:00');
$invitations = new Invitations(new InMemoryInvitationStore(), new TokenHasher(str_repeat('k', 32)), new LinkFormat(Url::fromString('https://club.example/join')), $clock);

$issued = $invitations->invite('course:intro', 'member-1', 'ada@example.org');
$clock->modify('+7 days');
self::assertSame(InvitationStatus::Expired, $invitations->open($issued->token)?->status);
```
