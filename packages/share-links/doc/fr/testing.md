<!-- phil-dev source-sha256=9c727898aabefe5ae34397eba23065d8ac332c34093de694b91d015f4bf02d12 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. Elle vérifie la forme
des jetons, des ressources et des liens, l'expiration et la révocation à leurs bornes, l'ordre des refus, les mots de
passe, les branches et les conteneurs désactivés, le compte des visites par jour UTC, l'empreinte et l'alerte passé un
seuil. Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

Le paquet lit des octets non fiables : le jeton d'une adresse, un mot de passe, l'identifiant d'une ressource. Sa
cible de fuzz, `share-links-tokens`, vérifie que chacun est refusé sans erreur, ou n'ouvre que son propre lien :

```sh
vendor/bin/phil-dev fuzz share-links-tokens
```

## Tester du code qui se sert des liens

Utilisez `InMemoryShareLinkStore`, `InMemoryVisitStore` et `InMemoryDailySalts`, et passez chaque moment
explicitement : aucune méthode ne lit l'horloge. `passwordOptions: ['cost' => 4]` garde le hachage des mots de passe
rapide dans les tests.
