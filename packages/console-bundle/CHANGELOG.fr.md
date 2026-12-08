<!-- phil-dev source-sha256=918cca37ecfb039e6bf1aabdc95227c7e10012305a44377837924dde6ad255c3 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/console-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/), et les versions suivent le
[versionnage sémantique](https://semver.org/).

## Non publié

La prochaine version est la 0.2.0-alpha : une classe est retirée.

### Modifié

- Exige la dernière version mineure de chaque dépendance (`symfony/service-contracts` 3.8) et de chaque dépendance de
  développement (`monolog/monolog` 3.13).
- Le service `phil_console.clock` est le `NativeClock` de Symfony : `symfony/clock` passe des dépendances de
  développement aux dépendances.

### Retiré

- `Infrastructure\Runtime\SystemClock`, l'horloge du système propre au bundle : le `NativeClock` de Symfony la
  remplace.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- `Domain\Attribute\ForbidEnvironment` : un attribut répétable des classes et méthodes de commande qui nomme les
  environnements du noyau dans lesquels une commande refuse de s'exécuter, au moins un, chaque nom vérifié.
- `Domain\Attribute\ConfirmEnvironment` : un attribut répétable des classes et méthodes de commande qui nomme les
  environnements qui demandent une confirmation, tous les environnements sans nom.
- `Domain\ValueObject\EnvironmentGuards` : les gardes d'une commande, les environnements de chaque attribut
  additionnés.
- `Domain\ValueObject\ConsoleSettings`, `Domain\TimestampFormat` (`iso`, `relative`) et `Domain\SummaryMode`
  (`always`, `verbose`, `never`).
- `Domain\ValueObject\RunSummary` : le code de sortie d'une commande, sa durée, la mémoire ajoutée et le pic, sur une
  ligne.
- `Domain\Exception\ConsoleException`, `InvalidGuard` et `EnvironmentRefused`, dont le code 77 est le code de sortie
  d'une commande refusée.
- `Application\Contract\DebugSwitch` et `MemoryGauge` : les ports de `--debug-phil` et de la mémoire du résumé.
- `Application\EnvironmentGuard` : une commande refusée là où elle est interdite, le nom de l'environnement demandé là
  où elle exige une confirmation, une exécution non interactive refusée à cet endroit à moins que
  `--force-environment` soit donné.
- `Infrastructure\Console\CommandGuardReader` : les attributs d'une commande lus sur la classe qui porte son code et sur
  la méthode qu'elle exécute, les commandes paresseuses et tracées déballées.
- `Infrastructure\Console\ConsoleOptions` : `--timestamps`, `--force-environment` et `--debug-phil` ajoutées à la
  commande en cours, une option que la commande définit à sa façon lui étant laissée.
- `Infrastructure\Console\StreamStamps` et `LineStamper` : l'heure devant chaque ligne des flux standard et d'erreur,
  ajoutée à leurs octets par un filtre de flux, en gris sur une sortie décorée.
- `Infrastructure\EventListener\ConsoleListener` : les options, les gardes, les horodatages et les journaux de
  débogage avant une commande, le résumé après, ce qu'une exécution a attaché détaché à sa fin ou à la
  réinitialisation.
- `Infrastructure\Monolog\ChannelDebugSwitch` et `OutputHandler` : les journaux de débogage des canaux Monolog écrits
  sur la sortie d'erreur en texte brut pour l'exécution.
- `Infrastructure\Command\LintGuardsCommand` : `lint:console-guards`, les commandes gardées en tableau ou en JSON, un
  échec quand une commande demande une confirmation là où elle est interdite.
- `Infrastructure\Runtime\PhpMemoryGauge` et `SystemClock`.
- `Infrastructure\DependencyInjection\LoggerChannelsPass` : les canaux Monolog du conteneur donnés à l'interrupteur de
  débogage, l'interrupteur retiré sans canal.
- `PhilConsoleBundle` et la configuration `phil_console` : les horodatages, le résumé et les canaux de débogage.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- Le banc d'essai de l'écouteur et de l'horodatage.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
