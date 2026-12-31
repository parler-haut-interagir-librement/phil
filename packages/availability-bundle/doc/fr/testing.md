<!-- phil-dev source-sha256=5b6101fb2aa7f59ab84d8ab133ae4d5221c448365d5ed9fecd2d838fee174dd6 -->
# Tests

Les tests du bundle couvrent les services, les pages au travers d'un noyau, les intégrations, la configuration, la recette et
les deux catalogues.

Les services tournent sur SQLite, puis sur MySQL, MariaDB et PostgreSQL quand `PHIL_TEST_MYSQL_URL`,
`PHIL_TEST_MARIADB_URL` et `PHIL_TEST_POSTGRESQL_URL` nomment un serveur. Là, des processus séparés inscrivent une
absence et réservent la même heure en même temps : la réservation est refusée, ou la page de l'absence la liste.

Pas essayé : les pages dans un navigateur, au clavier et avec un lecteur d'écran.

## Dans votre application

Donnez aux tests un `HolidaySource` à eux, pour qu'aucun ne lise le réseau :

```yaml
# config/services_test.yaml
services:
    Phil\Availability\Contract\HolidaySource:
        class: App\Tests\FixedHolidays
```

Une ressource est en absence quand `Reservations::check()` répond `ViolationCode::Unavailable`.
