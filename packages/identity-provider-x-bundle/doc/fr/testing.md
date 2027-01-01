<!-- phil-dev source-sha256=810b4c6025ffbe381a7185c22df53b7d4be617cd88e448b672a13face1ec8903 -->
# Tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire s'exécute sans noyau, sans base de données et sans réseau. `XSignInTest` tient lieu de X avec le
`MockHttpClient` de Symfony : il vérifie chaque requête envoyée, et répond ce que chaque test a choisi. Les noms
d'hôte sont fixés, de sorte que phil/safe-http ne résout rien et applique quand même sa garde.

## La cible de fuzzing

`tests/Fuzz/x-profile.php` lit du JSON que personne n'a écrit comme ce que X dit d'une personne. Elle n'accepte qu'une
identité dans ses bornes, son adresse jamais vérifiée, ou `Refused` :

```sh
composer fuzz -- x-profile
```
