<!-- phil-dev source-sha256=1be48ce68db19186f11206cea28aaadef8b3a11bb2999dd830ae21aeb6bdb408 -->
# Tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire s'exécute sans noyau, sans base de données et sans réseau. `tests/Fixture/FakeMicrosoft` tient lieu
de Microsoft : le document de découverte de chaque locataire, un jeu de clés avec une clé RSA faite pour l'exécution,
et un point de terminaison des jetons qui répond par le jeton d'identité qu'un test a signé. Les noms d'hôte sont
fixés, de sorte que phil/safe-http ne résout rien et applique quand même sa garde.

## La cible de fuzzing

`tests/Fuzz/microsoft-claims.php` lit du JSON que personne n'a écrit comme ce que Microsoft dit d'une personne. Elle
n'accepte qu'une identité dans ses bornes, son adresse jamais vérifiée, ou `Refused` :

```sh
composer fuzz -- microsoft-claims
```
