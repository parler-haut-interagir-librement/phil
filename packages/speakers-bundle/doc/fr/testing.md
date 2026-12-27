<!-- phil-dev source-sha256=52b512fc834463b5d6e92b37ca816b0fe65cf633e0c8f2070e02f9cda84c6072 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

| Suite | Ce qu'elle couvre |
|---|---|
| `tests/Unit` | Chaque service sur SQLite : profils, événements, conférences, disponibilités, diapositives, liens, avis et messages, chaque refus, un écouteur ou un serveur qui échoue, deux requêtes à la fois ; les formulaires, les contrôleurs, la configuration et les services. |
| `tests/Functional` | Le bundle dans une application : tout le parcours d'une personne qui présente et d'une personne inscrite, chaque formulaire refusé, un membre dont le profil se ferme, une personne effacée, un gestionnaire d'entités à part, une application sans Twig, Messenger ni Mailer. |
| `tests/Integration` | Les tables sur MySQL 8.4, MariaDB 11.8 et PostgreSQL 17, les clés comparées octet par octet, et quatre processus qui font la même chose au même instant. |
| `tests/Browser` | Les pages dans Chrome : au clavier et sans JavaScript, sur 320 pixels de large, vérifiées par axe-core en anglais et en français. |

La suite d'intégration lit `PHIL_TEST_MYSQL_URL`, `PHIL_TEST_MARIADB_URL` et `PHIL_TEST_POSTGRESQL_URL` ; les essais
d'un serveur sans sa variable sont sautés. La migration qu'écrit `doctrine:migrations:diff` a été jouée sur
MariaDB 11.8, à l'aller et au retour, et elle ne laisse rien à changer.

## Tester une application

Testez surtout votre `AttendeeDirectory` : une personne inscrite à la conférence, une inscrite à une autre, et une page
qui commence après la dernière personne. L'heure vient du service `clock` : `Symfony\Component\Clock\MockClock` ouvre
les avis sans attendre la fin de la conférence.
