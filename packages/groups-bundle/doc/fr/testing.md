<!-- phil-dev source-sha256=3c6353d16bb31785abad34cd97c824483d2645df4861c8115f54a8749cc8922e -->
# Tests

```sh
composer test -- packages/groups-bundle/tests
```

| Suite | Ce qu'elle couvre |
|---|---|
| `tests/Unit/Domain` | Les règles des identifiants, des slugs, des noms et des descriptions ; les visibilités et les rôles ; les entités ; ce qu'une personne voit d'un groupe. |
| `tests/Unit/Application` | Créer, réviser, supprimer ; adhérer, demander, inviter, approuver, quitter, retirer, les rôles, le dernier organisateur, oublier une personne ; les rencontres, les occurrences au changement d'heure, les présences et leurs permissions ; la page et le répertoire ; le module `meetings`. |
| `tests/Unit/Infrastructure` | Un même contrat exécuté contre les dépôts en mémoire et Doctrine sur SQLite ; les politiques de création au-dessus de `phil/trust-levels` ; les gabarits ; les pages, rendues par les routes de `config/routes.php` avec les messages du bundle, et le formulaire d'un groupe. |
| `tests/Unit/PhilGroupsBundleTest.php` | La configuration, les services en mémoire, le mapping Doctrine. |

La suite d'intégration, sous `tests/Integration`, exécute les dépôts Doctrine sur MySQL 8.4 et PostgreSQL 17, à
`PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL`, et est sautée sans eux : elle migre les tables de la version
précédente avec leurs lignes, la migration suivante n'a rien à faire, et deux identifiants qui diffèrent par la casse,
les accents ou une espace finale ne sont jamais mêlés.

Les autres tests n'ont besoin d'aucun serveur.

## Fuzzing

`tests/Fuzz/group-form.php` envoie au formulaire d'un groupe un texte que personne n'a écrit : le formulaire ne lève
jamais d'exception, et un formulaire qu'il accepte donne un groupe que le contexte accepte aussi.

```sh
composer fuzz -- group-form
```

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
