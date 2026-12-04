<!-- phil-dev source-sha256=6daa904b0e3539598eab2e6454bcd330ea3cefd9f7b49132e5df10063f2d3b29 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau ni réseau : le service sur le magasin en mémoire, et le même
contrat de magasin sur le magasin en mémoire et sur le magasin DBAL au-dessus de SQLite en mémoire, les courses d'une
acceptation jouées par des déclencheurs. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

La cible de fuzz `email-address`, sous `tests/Fuzz`, donne n'importe quels octets au lecteur d'adresses : il lit une
adresse qui se relit à l'identique, ou la refuse par `InvalidInvitation`, jamais autre chose. Le banc
`InvitationsBench` mesure une adresse lue, un lien ouvert et un lien partagé accepté.

## Tester du code qui invite

Bâtir `Invitations` sur un `InMemoryInvitationStore` avec la `MockClock` de Symfony, et avancer l'horloge pour franchir
une échéance ou une fenêtre de quota :

```php
$clock = new MockClock('2026-12-01 10:00:00');
$invitations = new Invitations(new InMemoryInvitationStore(), new TokenHasher(str_repeat('k', 32)), new LinkFormat(Url::fromString('https://club.example/join')), $clock);

$issued = $invitations->invite('course:intro', 'member-1', 'ada@example.org');
$clock->modify('+7 days');
self::assertSame(InvitationStatus::Expired, $invitations->open($issued->token)?->status);
```
