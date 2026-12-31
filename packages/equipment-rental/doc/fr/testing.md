<!-- phil-dev source-sha256=d554923ad235e06caf816e49e231474606e0570ddd80d644292f9589e70ceb1f -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute avec les magasins en mémoire, sans noyau, sans base de données et sans
réseau. Un de ses tests tire des locations au hasard et vérifie que la prochaine période donnée est la première
acceptée. Un autre suit une salle avec les vrais services de `phil/reservation-bundle`, comme dans
[Louer](renting.md#les-accessoires-dune-salle).

## Tester une application

Les magasins en mémoire et `Symfony\Component\Clock\MockClock` font tourner toute la bibliothèque sans base de données :
le [démarrage rapide](../../README.fr.md#démarrage-rapide) est un exemple complet. Ils ne montrent pas deux choses, que
l'application teste sur sa propre base de données :

- `Rentals::exclusively()` en mémoire ne verrouille rien : lancez deux demandes en même temps pour la dernière pièce, et
  vérifiez qu'une est refusée ;
- elle ne défait rien non plus : faites échouer un mouvement de la réserve pendant une remise, et vérifiez que la
  location n'est pas partie.
