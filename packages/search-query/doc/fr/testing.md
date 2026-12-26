<!-- phil-dev source-sha256=fb52a1dc92802ba2e49ac2c265c30569465d668468d73bb4ad67fe859df9c1ce -->
# Tests

Les tests du paquet ne sont pas encore écrits. Ils s'exécuteront sans noyau, sans base de données et sans réseau :

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

Pour tester votre propre code, lisez un texte écrit à la main et donnez à l'analyseur un instant fixe, pour que
`today` soit toujours le même jour. Une `Query` se construit aussi à partir de clauses, sans analyseur.
