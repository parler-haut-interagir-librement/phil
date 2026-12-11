<!-- phil-dev source-sha256=885cfaf5d82d3377b904d7b8d81c17111d71d1320bf2101ebc43782346c5aafa -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans réseau ni navigateur. Les écrivains sont vérifiés contre les
exemples de la RFC 8949, annexe A, et les bornes de chaque largeur d'en-tête ; les authentificateurs contre
`phil/webauthn`, exigé en développement, qui lit leurs clés et vérifie leurs inscriptions et leurs connexions comme le
ferait une partie de confiance. Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.
