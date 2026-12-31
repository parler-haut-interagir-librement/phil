<!-- phil-dev source-sha256=27efec7cdb3497a521c98550086de73efe5097705c9b31d33cb547a7e85c36af -->
# Tests

Les tests du bundle couvrent les services, les pages au travers d'un noyau, les intégrations, la configuration, la recette et
les deux catalogues.

Les services tournent sur SQLite, puis sur MySQL et PostgreSQL quand `PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL`
nomment un serveur. Là, des processus séparés inscrivent une absence et réservent la même heure en même temps : la
réservation est refusée, ou la page de l'absence la liste.

Pas essayé : MariaDB, et les pages dans un navigateur, au clavier et avec un lecteur d'écran.

## Dans votre application

Donnez aux tests un `HolidaySource` à eux, pour qu'aucun ne lise le réseau :

```yaml
# config/services_test.yaml
services:
    Phil\Availability\Contract\HolidaySource:
        class: App\Tests\FixedHolidays
```

Une ressource est en absence quand `Reservations::check()` répond `ViolationCode::Unavailable`.
