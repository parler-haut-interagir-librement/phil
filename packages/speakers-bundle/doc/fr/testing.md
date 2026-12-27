<!-- phil-dev source-sha256=c9e33807378c36c296fa05571ebb9a992c4dc378d11e15443472e627f225f3b9 -->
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
| `tests/Integration` | Les tables sur MySQL 8.4 et PostgreSQL 17, les clés comparées octet par octet, et quatre processus qui font la même chose au même instant. |
| `tests/Browser` | Les pages dans Chrome : au clavier et sans JavaScript, sur 320 pixels de large, vérifiées par axe-core en anglais et en français. |

La suite d'intégration lit `PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL`, et elle est sautée sans elles. MariaDB
n'est pas encore essayé.

## Tester une application

Testez surtout votre `AttendeeDirectory` : une personne inscrite à la conférence, une inscrite à une autre, et une page
qui commence après la dernière personne. L'heure vient du service `clock` : `Symfony\Component\Clock\MockClock` ouvre
les avis sans attendre la fin de la conférence.
