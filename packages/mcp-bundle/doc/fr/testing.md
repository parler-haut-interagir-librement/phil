<!-- phil-dev source-sha256=97249334d8e3b092d7ad3a17009810f3d146d9ffff01ffcb360b31f9f2f676c6 -->
# Tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans réseau ni base de données :

- les règles, les approbations et le catalogue face aux outils de `tests/Fixture`, qui gardent chaque appel qu'ils ont
  exécuté ;
- le chargeur au travers du SDK lui-même : un `Registry`, son `CallToolHandler` et une session en mémoire, pour qu'un
  refus soit vérifié tel que l'agent le reçoit — un appel qui écrit refusé sans approbation, puis exécuté une fois
  approuvé ;
- l'appelant tiré du jeton de sécurité de phil/api-keys-bundle, la limite de débit sur symfony/rate-limiter, les
  approbations dans l'`ArrayAdapter` de Symfony sur une horloge simulée ;
- l'appelant OAuth, et le refus d'un jeton sans la portée du serveur tel que le pare-feu le rend — 403
  `insufficient_scope` avec les métadonnées du RFC 9728 —, sur l'`OAuth2ScopeVoter` de Symfony ;
- la page des approbations rendue par Twig avec les gabarits et les routes du bundle, sa vérification CSRF, et son
  refus du jeton d'accès d'un agent ;
- le journal dans la piste de phil/audit-bundle, gardée en mémoire ;
- les commandes avec le `CommandTester` de Symfony, et le conteneur que le bundle construit.

La suite d'intégration, sous `tests/Integration`, fait courir des appels identiques dans des processus séparés sur des
approbations gardées dans des fichiers : avec le verrou, l'unique approbation exécute un appel ; sans lui, la même
course l'exécute plus d'une fois, ce qui montre que le test voit la course.

Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.
