<!-- phil-dev source-sha256=0bcc3117ae57ba94d2b4d76fb4fdf5bcab844fcf0b5ac4a08a6ccae6eb34d09a -->
# Tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire s'exécute sans noyau, sans base de données et sans réseau. `DiscordSignInTest` tient lieu de Discord
avec le `MockHttpClient` de Symfony : il vérifie chaque requête envoyée, et répond ce que chaque test a choisi. Les
noms d'hôte sont fixés, de sorte que phil/safe-http ne résout rien et applique quand même sa garde.

## La cible de fuzzing

`tests/Fuzz/discord-profile.php` lit du JSON que personne n'a écrit comme ce que Discord dit d'une personne. Elle
n'accepte qu'une identité dans ses bornes, son adresse jamais vérifiée, ou `Refused` :

```sh
composer fuzz -- discord-profile
```
