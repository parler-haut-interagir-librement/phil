<!-- phil-dev source-sha256=7061a056b6f0526fbe71267de79ba3f9019eff1042a6d43749b6cdef0e3b3daf -->
# Tests

```sh
composer test -- packages/groups-bundle/tests
```

| Suite | Ce qu'elle couvre |
|---|---|
| `tests/Unit/Domain` | Les règles des identifiants, des slugs, des noms et des descriptions ; les visibilités et les rôles ; les entités ; ce qu'une personne voit d'un groupe. |
| `tests/Unit/Application` | Créer, réviser, supprimer ; adhérer, demander, inviter, approuver, quitter, retirer, les rôles, le dernier organisateur, oublier une personne ; les rencontres, les occurrences au changement d'heure, les présences et leurs permissions ; la page et le répertoire ; le module `meetings`. |
| `tests/Unit/Infrastructure` | Un même contrat exécuté contre les dépôts en mémoire et Doctrine sur SQLite ; les politiques de création au-dessus de `phil/trust-levels`. |
| `tests/Unit/PhilGroupsBundleTest.php` | La configuration, les services en mémoire, le mapping Doctrine. |

Les tests n'ont besoin d'aucun serveur.

## Tester le code qui utilise des groupes

Réglez `store: memory` dans l'environnement de test, avec un `Spaces` au-dessus de `Phil\Spaces\InMemorySpaceStore` et
une `Symfony\Component\Clock\MockClock` réglée comme horloge, ou construisez les services à la main au-dessus de
`InMemoryGroupRepository` et `InMemoryMeetingRepository`.

## Banc d'essai

`tests/Benchmark/GroupsBundleBench.php` lit la page d'un groupe de 500 membres pour l'un d'eux, ainsi que les
occurrences à venir sur trois mois d'un groupe qui compte 100 rencontres hebdomadaires, au-dessus de dépôts en mémoire.

```sh
composer bench -- -- --group=groups-bundle
```
