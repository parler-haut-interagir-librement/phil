<!-- phil-dev source-sha256=f2daecac6fd2154a6f4c079799df2b366eb17ee1487c7dda6c02fb6f2884970d -->
# Tests

- `tests/Unit` tient les magasins à leur contrat sur SQLite en mémoire, et vérifie les tables, les services, les
  accessoires d'une salle et les traductions.
- `tests/Functional` parcourt les pages d'une petite application : une location du formulaire à son retour, une période
  prise, les rôles et les jetons, une remise en état, un dépôt réglé, un formulaire envoyé deux fois.
- `tests/Integration` passe le même contrat sur les serveurs que nomment ces variables, et est sauté sans elles :
  `PHIL_TEST_MYSQL_URL`, `PHIL_TEST_MARIADB_URL`, `PHIL_TEST_POSTGRESQL_URL`. Les tables des tests commencent par
  `phil_rental_test_` et `phil_rental_test_stock_`, et sont d'abord supprimées : nommez une base qui leur est propre.
  Plusieurs processus y demandent aussi les mêmes pièces en même temps.

Dans vos propres tests, `phil_stockroom.store: memory` garde le stock et les locations en mémoire, sans les pages.
