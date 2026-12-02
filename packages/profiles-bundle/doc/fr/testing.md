<!-- phil-dev source-sha256=8a516fa574ebe715655217d8bfd9822b7163669e427af8d29c748d2b20eeec9d -->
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

Les tests n'ont besoin ni de serveur ni de réseau.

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
