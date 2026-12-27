<!-- phil-dev source-sha256=14f90096ea70909f395dbe9e04d9cdf99af80630258e3634f5390848b0f2a026 -->
# Tests

```sh
composer test -- packages/profiles-bundle/tests
```

| Suite | Ce qu'elle couvre |
|---|---|
| `tests/Unit/Domain` | Les règles des membres, des noms, des textes et des clés ; les audiences et les lecteurs ; les définitions de champs ; les entités. |
| `tests/Unit/Application` | La création, le changement de nom, les parties, les champs, l'effacement ; la page pour chaque lecteur ; l'annuaire et ses filtres ; les données structurées ; l'historique des noms ; la vérification des liens. |
| `tests/Unit/Infrastructure` | Un même contrat exécuté contre les dépôts en mémoire et Doctrine sur SQLite ; l'accès par-dessus `phil/user-blocks` ; le lecteur des liens `rel="me"` ; le vérificateur HTTP sur le client factice de Symfony. |
| `tests/Unit/PhilProfilesBundleTest.php` | La configuration, les services en mémoire, le mapping Doctrine. |

La suite d'intégration, sous `tests/Integration`, exécute les dépôts Doctrine sur MySQL 8.4 et PostgreSQL 17, à
`PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL`, et est sautée sans eux : elle migre les tables de la version
précédente avec leurs lignes, la migration suivante n'a rien à faire, et deux identifiants qui diffèrent par la casse,
les accents ou une espace finale ne sont jamais mêlés.

Les autres tests n'ont besoin ni de serveur ni de réseau.

## Tester le code qui utilise des profils

Réglez `store: memory` dans l'environnement de test, avec un `Symfony\Component\Clock\MockClock` comme horloge, ou
construisez les services à la main par-dessus `InMemoryProfileRepository`. Pour la vérification des liens, nommez un
vérificateur de votre cru dans `link_verification.checker`, ou donnez un `MockHttpClient` au vérificateur du bundle.

## Fuzzing

Le lecteur des liens `rel="me"` a une cible de fuzzing, `tests/Fuzz/rel-me.php`, exécutée sur n'importe quel HTML :

```sh
composer fuzz -- rel-me
```

## Banc d'essai

`tests/Benchmark/ProfilesBundleBench.php` lit la page d'un profil qui remplit cinquante champs, une page de l'annuaire
filtrée sur un champ parmi 2 000 profils inscrits, et les liens `rel="me"` d'une page de 512 Kio, sur un dépôt en
mémoire.

```sh
composer bench -- -- --group=profiles-bundle
```
