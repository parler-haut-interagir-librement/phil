<!-- phil-dev source-sha256=f74562c043b0c26a79ee48b804377f973965321c06850e1efc7bee00cb300b9e -->
# Tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire s'exécute sans noyau, sans base de données et sans réseau. `FacebookSignInTest` tient lieu de
Facebook avec le `MockHttpClient` de Symfony : il vérifie chaque requête envoyée, et répond ce que chaque test a
choisi. Les noms d'hôte sont fixés, de sorte que phil/safe-http ne résout rien et applique quand même sa garde.

## La cible de fuzzing

`tests/Fuzz/facebook-profile.php` lit du JSON que personne n'a écrit comme ce que Facebook dit d'une personne. Elle
n'accepte qu'une identité dans ses bornes, son adresse jamais vérifiée, ou `Refused` :

```sh
composer fuzz -- facebook-profile
```
