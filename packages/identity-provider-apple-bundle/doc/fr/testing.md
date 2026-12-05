<!-- phil-dev source-sha256=2d17222c10aad40468944227b7249c2fd02adc6caabf4fc3764b5f344546fac6 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. Dans le monodépôt,
Infection maintient le paquet à 100 % des mutants couverts.

## L'Apple local

`tests/Fixture/FakeApple` tient lieu d'Apple, hors ligne :

- son document de découverte est une fixture formée comme Apple la publie, dans `tests/Fixture` ;
- son jeu de clés contient une clé RSA faite pour l'exécution, et `FakeApple::sign()` signe avec elle des jetons
  d'identité et des notifications, ou avec une autre clé pour tester une signature forgée ; `signRaw()` signe un contenu
  qui n'est pas du JSON ;
- son point de terminaison des jetons répond avec le jeton d'identité qu'un test a choisi, et chaque requête est gardée,
  avec ses en-têtes et son corps ;
- `FakeApple::teamKey()` fabrique une clé d'équipe sur P-256, et `teamKeySigned()` vérifie la signature d'un secret
  client ;
- le nom d'hôte est épinglé à une adresse publique de la plage de documentation, si bien que phil/safe-http ne résout
  rien et applique quand même sa garde ; le transport HTTP est le `MockHttpClient` de Symfony.

`SignInHarness` construit `AppleSignIn` comme le font les services du bundle — la découverte, le client et la
vérification des revendications de Symfony sur l'Apple local, le secret client signé par `PemTeamKey` —, avec un pool et
une horloge à une heure fixe. `NotificationHarness` construit la réception sur les magasins en mémoire de
phil/identity-provider-bundle : un compte lié au sujet Apple, avec deux sessions ouvertes.

## La cible de fuzz

`tests/Fuzz/apple-claims.php` lit du JSON que personne n'a écrit comme les revendications d'un jeton d'identité Apple,
et l'entrée elle-même comme le champ `user` de la réponse d'Apple. Elle n'accepte que `Refused`, ou une identité dont le
sujet est imprimable, dont l'adresse n'est tenue pour vérifiée que sur l'autorité d'Apple, et dont le nom est de l'UTF-8
valide sans caractère de contrôle ni de format, 200 caractères au plus :

```sh
composer fuzz -- apple-claims
```

Ses graines sont dans `tests/Fuzz/corpus/apple-claims`.
