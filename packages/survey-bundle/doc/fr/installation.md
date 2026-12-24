<!-- phil-dev source-sha256=dc04cafb742fbee2456189ddca9ef4741f37627f6cf86f9d481088d019b21ddd -->
# Installation

```sh
composer require phil/survey-bundle
```

Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
Phil\SurveyBundle\PhilSurveyBundle::class => ['all' => true],
```

Le paquet exige PHP 8.5 ou une version plus récente, et Symfony 8.2.2 ou une version plus récente.

## Les tables

Avec l'ORM de Doctrine, le bundle ajoute ses tables au schéma que génère l'ORM : `doctrine:migrations:diff` écrit donc
leur migration. Sans l'ORM, `Infrastructure\Doctrine\SurveyTables::configure()` les ajoute à un `Schema` de DBAL. Les
tables ont le préfixe `phil_survey_`, sur la connexion `phil_survey.connection`.

## Les pages

Activez la protection CSRF de Symfony, dont les formulaires ont besoin, et importez les routes :

```yaml
# config/packages/framework.yaml
framework:
    csrf_protection: true
```

```yaml
# config/routes/phil_survey.yaml
phil_survey:
    resource: '@PhilSurveyBundle/config/routes.php'
    prefix: /survey
```

Les réponses au formulaire public sont limitées, et la limite compte dans `cache.app`. En production, le conteneur ne se
construit pas quand cette réserve est propre à chaque serveur, comme elle l'est par défaut : nommez une réserve partagée,
ou dites que l'application tourne sur un seul serveur
([configuration](configuration.md#la-limite-du-formulaire-public)).

Les gabarits emploient la fonction `html_attr` de `twig/html-extra` : installez `twig/extra-bundle` pour l'enregistrer.
Avec AssetMapper et Symfony UX, le contrôleur Stimulus `progress` de `assets/` est enregistré par Symfony Flex ; les
pages fonctionnent sans lui.

## La purge

Le calendrier `phil_survey` exige `symfony/scheduler` et `symfony/messenger`, et s'exécute avec
`bin/console messenger:consume scheduler_phil_survey` ; avec `symfony/lock`, il tourne dans un seul *worker* à la fois.

### L'état de la planification

Le bundle ajoute en tête `stateful: true` et `process_only_last_missed_run: true` à `scheduler.schedules.phil_survey`.
La planification garde sa dernière exécution dans le pool `cache.scheduler`, bâti sur `cache.app`, pour qu'un *worker*
qui redémarre reprenne où le précédent s'est arrêté, et, quand le service `lock.factory` existe, elle tourne sous le
verrou `scheduler_phil_survey`, dans un seul *worker* à la fois. Après un arrêt, les purges manquées entre-temps n'en
font qu'une : une purge retire chaque réponse passé sa conservation quand elle tourne, et une deuxième ne trouverait
plus rien à retirer.

Les options de l'application passent par-dessus celles-ci, par exemple :

```yaml
# config/packages/scheduler.yaml
scheduler:
    schedules:
        phil_survey:
            cache_pool: cache.shared        # a pool every host reads
            lock_factory: app.lock_factory  # a lock store every host shares
```

`stateful: false`, sans `lock_factory`, retire l'état et le verrou. `cache.app` garde ses éléments sur le système de
fichiers par défaut, et `lock.factory` prend le magasin que l'application donne au composant Lock, comme `LOCK_DSN` dans
la recette de Symfony : quand les *workers* de la planification tournent sur plusieurs hôtes, donnez-leur un pool et un
magasin de verrous partagés, comme Redis ou une base de données, sinon chaque hôte garde son propre état et son propre
verrou. Un verrou empêche seulement deux *workers* d'envoyer la même exécution : un message que Messenger livre de
nouveau après un échec atteint quand même le *handler* une deuxième fois.
