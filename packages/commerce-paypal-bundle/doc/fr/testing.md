<!-- phil-dev source-sha256=240d0f29ceb58396d9ff9c6ff28990802ebd6858e2f4f77b69ca26f0162eed12 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données et sans réseau. Dans le monodépôt,
Infection tient le paquet à 100 % des mutants couverts.

## Le PayPal local

`tests/Fixture/FakePayPal` tient lieu de PayPal, hors ligne :

- il répond un jeton d'accès à chaque demande de jeton, les requêtes qu'un test met en file par méthode et chemin —
  commandes, captures, autorisations, remboursements et erreurs écrits à la main comme les montre la référence de
  l'API de PayPal —, et `404` à toute autre ;
- il garde chaque requête, avec ses en-têtes et son corps, pour qu'un test vérifie le montant, le `PayPal-Request-Id`,
  et l'événement envoyé dans une vérification ;
- `FakePayPal::event()` écrit un événement comme le webhook de PayPal le poste, et `FakePayPal::headers()` ses
  en-têtes de transmission ;
- les hôtes de PayPal sont épinglés sur des adresses de la plage de documentation, si bien que phil/safe-http ne
  résout rien et applique quand même sa garde ; le transport HTTP est le `MockHttpClient` de Symfony.

## La cible de fuzz

`tests/Fuzz/commerce-paypal-notifications.php` lit un corps que personne n'a écrit comme un événement que PayPal a
vérifié, et l'interprète : chacun donne une lecture dans ses bornes ou `InvalidNotification`, jamais une autre
exception :

```sh
composer fuzz -- commerce-paypal-notifications
```

Ses graines sont dans `tests/Fuzz/corpus/commerce-paypal-notifications`. La vérification elle-même est celle de
PayPal, par le réseau, que le fuzzer n'appelle pas.

## Au bac à sable de PayPal

`tests/Integration/PayPalSandboxTest.php` crée une commande de 12,34 $ CA au bac à sable de PayPal, à capturer tout de
suite, et une autre à autoriser, et les relit en attente de leur acheteur, qu'aucun test ne peut être ; puis il demande
à PayPal de vérifier un webhook qu'il n'a jamais envoyé, ce que PayPal refuse. Il ne tourne qu'avec les identifiants
d'une app REST du bac à sable, et est sauté sinon :

```sh
PHIL_TEST_PAYPAL_CLIENT_ID=… PHIL_TEST_PAYPAL_CLIENT_SECRET=… vendor/bin/phpunit --no-configuration tests/Integration
```

Il appelle toujours le bac à sable : le service de production n'est jamais joint.
