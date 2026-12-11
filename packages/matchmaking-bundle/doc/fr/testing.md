<!-- phil-dev source-sha256=0f60fe6fd9830aa2dfc9b808056aac1119cf4a1123b450f5b051c82491d4c649 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans serveur de base de données et sans réseau, sur les
magasins en mémoire, les magasins Doctrine sur SQLite en mémoire, et une `MockClock`. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

## Fuzz et banc

La cible de fuzz `matchmaking-query` remet au secteur et au choix voulu d'un formulaire de recherche n'importe quelle
chaîne : chacun est lu ou refusé par `InvalidListing`, un secteur lu admet les annonces de ce secteur quelle que soit
leur casse et jamais une annonce en ligne sans qu'on le demande. La cible de fuzz `matchmaking-contact-code` remet à
`ContactCodeSigner::verify()` n'importe quelle chaîne comme code lu : elle est refusée par `InvalidContactCode`, ou lue
seulement quand elle est exactement l'adresse que son offre signe. `phil-dev fuzz` lance les deux.

Le banc `MatchmakingBench` mesure une recherche parmi mille annonces visibles d'un même secteur.

## Tester du code qui se sert du bundle

Mettez `store: memory` dans l'environnement de test, et donnez vos propres services `BlockList` et `MemberAges` ;
avec `response_time: true`, un `ResponseTimeOptIns` aussi. Avec
`participation: guardian_consent`, donnez un `GuardianConsent` sur les magasins en mémoire de `phil/guardian-consent`.
