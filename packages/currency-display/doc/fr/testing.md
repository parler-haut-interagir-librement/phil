<!-- phil-dev source-sha256=4ed2d4068a79d17d0c1475dd669dbe17049d1fe9c2b31fae3b0d7e4169ec8537 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau : les réponses des
deux banques sont rejouées depuis les fichiers de `tests/Fixture` par le `MockHttpClient` de Symfony. La suite
fonctionnelle, sous `tests/Functional`, démarre une petite application avec FrameworkBundle et TwigBundle, rend une
page de produit avec le filtre et le menu, et envoie le choix du menu. Dans le
monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

Trois cibles de fuzz vivent dans `tests/Fuzz` :

- `currency-display-rates` lit n'importe quels octets comme un taux, un choix du visiteur et une locale, et vérifie
  qu'un taux est refusé ou gardé comme rapport exact positif, que son inverse le défait, et que le visiteur voit une
  devise offerte ou celle de la vente ;
- `currency-display-sources` lit n'importe quels octets comme la réponse de l'une ou l'autre banque, son XML, son JSON
  ou son archive ZIP, et vérifie que la source donne des taux de rapports positifs au plus tard le jour demandé, ou
  `RateUnavailable`, jamais une autre erreur ni un avertissement ;
- `currency-display-return` lit n'importe quels octets comme la page où revenir après le menu, et vérifie qu'elle n'est
  gardée que si un navigateur la lit comme un chemin du site.

## Tester du code qui montre des prix indicatifs

Donnez à `IndicativePricing` un `ReferenceRates` sur une `FixedRateSource` et une `Symfony\Component\Clock\MockClock` :
les taux et le jour sont alors ceux du test.
