# Testing

- `tests/Unit` holds the stores to their contract on SQLite in memory, and checks the tables, the services, the
  accessories of a room and the translations.
- `tests/Functional` goes through the pages of a small application: a rental from the form to its return, a span taken,
  the roles and the tokens, a turnaround, a deposit settled, a form sent twice.
- `tests/Integration` runs the same contract on the servers these variables name, and is skipped without them:
  `PHIL_TEST_MYSQL_URL`, `PHIL_TEST_MARIADB_URL`, `PHIL_TEST_POSTGRESQL_URL`. The tables of the tests start with
  `phil_rental_test_` and `phil_rental_test_stock_`, and are dropped first: name a database of their own. Several
  processes also ask for the same pieces at once.

In your own tests, `phil_stockroom.store: memory` keeps the stock and the rentals in memory, without the pages.
