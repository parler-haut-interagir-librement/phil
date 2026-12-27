<!-- phil-dev source-sha256=d88eda1c84d8e7f105782d5404a0ddaf690b7f7ad98006bd473c14d581b6a5ab -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/automations` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.0-alpha.

### Ajouté

- `StepCounts` : combien d'exécutions ont passé chaque étape d'une automatisation, y ont été filtrées ou y ont échoué,
  pour voir où elle s'arrête sans ouvrir les exécutions une à une. `AutomationEngine` en prend un comme dernier
  argument, `$counts`, et ne compte rien sans lui ; `StepCount::ofEach()` liste chaque étape d'une définition avec ses
  nombres. Les nombres ne nomment ni exécution ni sujet, et restent après la purge des exécutions.
- `DbalStepCounts`, dont une migration ajoute la table `phil_automation_step_count`, et `InMemoryStepCounts`.

## 0.1.5-alpha - 2026-12-22

### Corrigé

- Un délai, une reprise et le bail d'une exécution durent le temps prévu autour d'un changement d'heure, quand l'horloge
  est dans un fuseau qui en a un : l'écart était d'une heure.

## 0.1.4-alpha - 2026-12-18

### Modifié

- Exige `phil/ddd` 0.1, le vocabulaire commun des bibliothèques et des bundles qui modélisent un domaine.
  `InvalidDefinition` et `InvalidPayload` implémentent `Phil\Ddd\Exception\DomainError` : une application les attrape
  avec les autres erreurs du domaine d'un seul `catch`. `UnknownComponent` et `ActionFailed`, un registre et l'échec
  d'une action, restent tels quels.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.1.3-alpha - 2026-12-16

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Accepte `phil/standard-webhooks` 0.2, la version mineure publiée le 2026-12-16, comme la 0.1.

### Sécurité

- Exige `symfony/cache`, `symfony/expression-language`, `symfony/http-client` et `symfony/http-foundation` en 8.2.2 :
  les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus
  acceptées. Les avis corrigés : `symfony/cache` `CVE-2026-149635` (élevé) et `CVE-2026-149637` (élevé) ;
  `symfony/expression-language` `CVE-2026-149633` (élevé) ; `symfony/http-client` `CVE-2026-151740` (élevé),
  `CVE-2026-149624`, `CVE-2026-149625`, `CVE-2026-149634`, `CVE-2026-149651`, `CVE-2026-149652`, `CVE-2026-151737`,
  `CVE-2026-151741` et `CVE-2026-149626` ; `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628`
  (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et
  `CVE-2026-150267`.

## 0.1.2-alpha - 2026-12-08

### Modifié

- Exige la dernière mineure de chaque dépendance (`symfony/http-client-contracts` 3.8, `symfony/service-contracts` 3.8),
  and of each development requirement (`doctrine/dbal` 4.6).
- Exige `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.

## 0.1.1-alpha - 2026-11-14

### Ajouté

- `ValidatedDefinitions` : des `Definitions` devant un autre stockage qui refusent, avec chaque problème, une définition
  que le `DefinitionValidator` n'accepte pas, ses conditions analysées par l'évaluateur qui les exécute ; l'installation
  le branche devant `DbalDefinitions`.

## 0.1.0-alpha - 2026-11-13

### Ajouté

- `AutomationDefinition`, `Step` (action, délai, filtre, branche), `StepPath`, `Condition`, `TriggerReference`,
  `Options` et `AutomationId` : une définition comme données, bornée en étapes, en imbrication, en options et en
  tailles.
- `DefinitionReader` et `DefinitionWriter` : le JSON d'une définition, lu strictement et écrit de façon canonique.
- `Catalogue`, `ComponentDescription`, `OptionSpec`, `OptionType` et `DefinitionValidator` : les déclencheurs, les
  actions et les langages de conditions enregistrés, leurs options pour un constructeur, et la vérification d'une
  définition avant sa publication.
- Les ports `Trigger`, `Action`, `CompensableAction`, `ConditionEvaluator`, `Definitions`, `RunStore` et `WebhookKeys`,
  et les attributs `AsAutomationTrigger` et `AsAutomationAction`.
- `ExpressionConditions` sur `SafeExpressionLanguage` : des conditions dans l'ExpressionLanguage de Symfony sans
  fonctions, sur le contenu de l'exécution, ses sorties et son sujet, avec un cache borné.
- `AutomationEngine` : une exécution par clé d'événement, un bail tenu par un enregistrement sur la révision lue, des
  actions avec des clés d'idempotence, des délais, des filtres, des branches, des reprises avec un recul de 30 secondes
  à une heure, et la compensation dans l'ordre inverse.
- `Payload`, `TriggerMatch`, `ActionContext`, `AutomationRun`, `RunId`, `RunState` et `CompletedStep` : des exécutions
  qui ne contiennent que des identifiants.
- `AdvanceRun`, `ResumeDueRuns`, leurs handlers et `AutomationsSchedule` pour Symfony Messenger et Scheduler.
- `WebhookAction` : un `POST` JSON signé selon Standard Webhooks, un `webhook-id` par étape d'une exécution, derrière le
  `NoPrivateNetworkHttpClient` de Symfony.
- `InMemoryDefinitions`, `InMemoryRunStore`, `DbalDefinitions` et `DbalRunStore`, testés sur MySQL 8.4 et PostgreSQL 17.
- Une cible de fuzzing pour `DefinitionReader`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
