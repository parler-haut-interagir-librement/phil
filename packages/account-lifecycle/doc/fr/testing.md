<!-- phil-dev source-sha256=0e67314264c8948fbeac3a67c27610ea34f005c2f611d20ab34415701def266b -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données et sans réseau. Dans le monodépôt,
Infection tient le paquet à 100 % des mutants couverts.

La cible de fuzz `keep-alive-token`, dans `tests/Fuzz`, lit toute entrée comme un jeton et vérifie qu'elle est
refusée par null seulement, ou lue comme le jeton même signé pour sa revendication ; elle signe aussi toute entrée
comme identifiant de compte et la relit pareille, ou la refuse par `InvalidAccount` seulement.

Le banc `LifecycleBench` mesure la décision sur un compte actif, la décision sur un compte averti sous une politique
de 8 rappels, et la vérification d'un jeton signé sous la dernière de 32 clés.

## Tester le code qui emploie le cycle de vie

`Lifecycle::decide()` ne demande aucun port : donnez-lui un instantané, un état et un moment.

```php
$lifecycle = new Lifecycle();
$account = new AccountSnapshot('member-1', new DateTimeImmutable('2024-01-01'), verifiedContact: true);

$decision = $lifecycle->decide($account, null, false, new DateTimeImmutable('2026-12-04'));
$decision->action;           // Action::Warn
$decision->state?->eraseAt;  // sixty days later
```

Pour tester l'exécuteur, donnez-lui une horloge qui n'avance que lorsque le test le dit,
`InMemoryLifecycleStateStore`, et des ports qui consignent ce qu'on leur demande.
