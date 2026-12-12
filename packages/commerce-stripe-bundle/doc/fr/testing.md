<!-- phil-dev source-sha256=e5c948ac4c5977b18690cd2a780c1f96b20c8fe8d6b6dd7c6722001ba82fccac -->
<!-- phil-dev source-sha256=0000 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. Dans le monodépôt,
Infection maintient le paquet à 100 % des mutants couverts.

## Le Stripe local

`tests/Fixture/FakeStripe` tient lieu de Stripe, hors ligne :

- il répond aux requêtes qu'un test met en file, par méthode et chemin — les objets de `tests/Fixture/stripe`, écrits
  à la main comme la référence de l'API de Stripe montre un PaymentIntent, une Checkout Session, un remboursement, un
  litige, un lecteur, une liste et les erreurs —, et `404` à toute autre ;
- il garde chaque requête, avec ses en-têtes et son corps encodé en formulaire décodé, de sorte qu'un test vérifie le
  montant, les métadonnées et l'en-tête `Idempotency-Key` envoyés ;
- `FakeStripe::event()` écrit un événement comme le webhook de Stripe l'envoie, et `FakeStripe::sign()` le signe à un
  moment donné avec un secret, pour tester une signature valide, expirée, falsifiée ou renouvelée ;
- `api.stripe.com` est épinglé à une adresse de la plage de documentation, de sorte que phil/safe-http ne résout rien
  et applique tout de même sa garde ; le transport HTTP est le `MockHttpClient` de Symfony.

## La cible de fuzzing

`tests/Fuzz/commerce-stripe-notifications.php` lit un en-tête `Stripe-Signature` et un corps que personne n'a écrits :
la signature ne se vérifie jamais sans le secret, et le corps, lu comme un événement vérifié, donne une lecture dans ses
bornes ou `InvalidNotification`, jamais une autre exception :

```sh
composer fuzz -- commerce-stripe-notifications
```

Ses germes sont dans `tests/Fuzz/corpus/commerce-stripe-notifications`.

## Contre le mode test de Stripe

`tests/Integration/StripeTestModeTest.php` crée un PaymentIntent dans le mode test de Stripe, le relit et l'annule ;
puis il en autorise un autre de 12,34 CAD avec `pm_card_visa`, la carte de test de Stripe, en capture 10,00 CAD et
vérifie que Stripe a reçu 10,00 et ne retient rien de plus ; enfin, il enregistre `pm_card_visa` pour un nouveau
client par un SetupIntent, la prélève hors session et vérifie que le PaymentIntent a réussi. Il ne s'exécute qu'avec une clé de test, et est ignoré
sinon :

```sh
PHIL_TEST_STRIPE_SECRET_KEY=sk_test_… vendor/bin/phpunit --no-configuration tests/Integration
```

Une clé de production n'est jamais utilisée : le test est ignoré pour toute clé qui ne commence pas par `sk_test_`.
