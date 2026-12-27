<!-- phil-dev source-sha256=4c6e1386237fc57cba93b7e2cbe177722a8e474578646880426ddb1bd1265d06 -->
# phil/reputation-bundle

**Laissez les membres reconnaître l'aide des autres dans Symfony : grand livre Doctrine, historique privé, corrections
avec leur raison et votes en série montrés aux modérateurs.**

phil/reputation-bundle est un bundle Symfony, sur
[phil/reputation](https://github.com/parler-haut-interagir-librement/reputation).

phil/reputation tient les règles : des points donnés seulement par les pairs, une limite quotidienne, un retrait exact,
les votes en série annulés, aucun vote négatif. Ce bundle les branche dans Symfony. Le grand livre tient dans une table
Doctrine, chaque changement passe sous un verrou par membre et dans une seule transaction, et ses événements partent
une fois le changement validé.

Un membre lit ses points et l'historique qui les explique. Une contribution qu'il n'a plus le droit de voir y est
cachée. Les modérateurs corrigent une réputation en donnant une raison, et voient les votes annulés parce que donnés en
série. Rien ici n'affiche un nombre en public, ne classe les membres ni n'ouvre un droit : phil/trust-levels-bundle en
décide, avec la réputation comme une mesure parmi d'autres.

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, table, contributions et routes. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec sa valeur par défaut. |
| [Utilisation](doc/fr/usage.md) | Reconnaître, retirer, corriger, les pages et les données personnelles. |
| [Intégrations](doc/fr/integrations.md) | Niveaux de confiance, modération, questions et réponses. |
| [Points d'extension](doc/fr/extension-points.md) | Ce que l'application fournit ou remplace, et les événements. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et comment tester une application. |
| [Référence](doc/fr/reference.md) | Chaque classe et service du bundle. |

## Démarrage rapide

```php
use Phil\ReputationBundle\Application\Recognitions;

$recognitions->recognize('helpful', by: $reader->id(), member: $answer->authorId(), subject: 'answer:'.$answer->id());
$recognitions->retract('helpful', by: $reader->id(), member: $answer->authorId(), subject: 'answer:'.$answer->id());
```

## Prérequis

PHP 8.5 ou plus récent, Symfony 8.2 ou plus récent et Doctrine DBAL 4.6 ou plus récent. Le grand livre est essayé sur
MySQL 8.4, PostgreSQL 17 et SQLite ; MariaDB est acceptée, pas encore essayée.

## Contribuer

Les contributions sont les bienvenues dans le monodépôt PHIL : lisez le [guide de contribution](CONTRIBUTING.fr.md) et
le [code de conduite](CODE_OF_CONDUCT.fr.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.fr.md), jamais dans une issue publique.

## Licence

MIT, © Philippe Gamache, faisant affaire sous le nom Le Gnome Archiviste ; un projet Parler Haut Interagir Librement.
Voir [LICENSE](LICENSE).
