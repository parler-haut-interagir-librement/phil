<!-- phil-dev source-sha256=f13177fa57f634129bd94519614ff221eb602b5a362d1a638700fd439432e831 -->
# Installation

```sh
composer require phil/scheduling-poll-bundle
```
Enregistrez ensuite le bundle dans `config/bundles.php` :

```php
Phil\SchedulingPollBundle\PhilSchedulingPollBundle::class => ['all' => true],
```
Le paquet exige PHP 8.5 ou une version plus récente avec `ext-intl` et `ext-mbstring`, Symfony 8.2.2 ou une version plus
récente, Doctrine ORM 3.7 et DBAL 4.5, et les composants Messenger, Mailer et Scheduler. Les pages exigent TwigBundle,
`twig/intl-extra` pour les dates écrites dans la langue de la page, et les recettes du kit PHIL UX.

## Les clés et la page des liens

Les liens sont hachés sous des clés de l'application, de 32 octets ou plus chacune, et mènent à la page de réponse :

```yaml
# config/packages/phil_scheduling_poll.yaml
phil_scheduling_poll:
    links:
        keys: ['%env(SCHEDULING_POLL_LINK_KEY)%']
        page: 'https://example.org/scheduling-poll/answer'
```
```sh
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'   # a key for SCHEDULING_POLL_LINK_KEY
```
Gardez la clé dans un secret de Symfony, jamais dans le dépôt. Pour la renouveler, mettez la nouvelle clé en premier et
gardez l'ancienne après elle jusqu'à ce que tous les liens envoyés sous elle aient expiré ; voir
[Vie privée](privacy.md#les-liens).

## Les tables

Le bundle fait correspondre ses entités pour Doctrine — `phil_scheduling_poll`, `phil_scheduling_poll_slot` et
`phil_scheduling_poll_respondent` — et ajoute les deux tables des liens, `phil_access_link_invitation` et
`phil_access_link`, au schéma que l'ORM génère. Une migration les écrit toutes :

```sh
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```
## Les routes

```yaml
# config/routes/phil_scheduling_poll.yaml
phil_scheduling_poll:
    resource: '@PhilSchedulingPollBundle/config/routes.php'
    prefix: /scheduling-poll
```
La page des liens, `links.page`, est l'adresse de la route `phil_scheduling_poll_answer` sous ce préfixe.

Les personnes qui se joignent à un sondage depuis un réseau sont limitées, et la limite compte dans `cache.app`. En
production, le conteneur ne se construit pas quand cette réserve est propre à chaque serveur, comme elle l'est par
défaut : nommez une réserve partagée, ou dites que l'application tourne sur un seul serveur
([configuration](configuration.md#la-limite-de-la-page-publique)).

## Le planificateur et le *worker*

Les échéances sont clôturées et les noms effacés par le planificateur `phil_scheduling_poll`, et les courriels sont
envoyés par les *handlers* des messages du bundle. Lancez un *worker* pour les deux :

```sh
php bin/console messenger:consume scheduler_phil_scheduling_poll async
```
Acheminez `Phil\SchedulingPollBundle\Application\Message\AnnounceChosenDate` et `SendChosenDate` vers un transport
asynchrone, afin qu'une clôture n'attende pas les courriels.

### L'état de la planification

Le bundle ajoute en tête `stateful: true` et `process_only_last_missed_run: true` à
`scheduler.schedules.phil_scheduling_poll`. La planification garde sa dernière exécution dans le pool `cache.scheduler`,
bâti sur `cache.app`, pour qu'un *worker* qui redémarre reprenne où le précédent s'est arrêté, et, quand le service
`lock.factory` existe, elle tourne sous le verrou `scheduler_phil_scheduling_poll`, dans un seul *worker* à la fois.
Après un arrêt, chaque message manqué entre-temps tourne une fois : une exécution ferme les sondages passé leur
échéance, jusqu'à `closing.batch`, ou efface ce qui a passé son délai, et l'exécution suivante continue.

Les options de l'application passent par-dessus celles-ci, par exemple :

```yaml
# config/packages/scheduler.yaml
scheduler:
    schedules:
        phil_scheduling_poll:
            cache_pool: cache.shared        # a pool every host reads
            lock_factory: app.lock_factory  # a lock store every host shares
```

`stateful: false`, sans `lock_factory`, retire l'état et le verrou. `cache.app` garde ses éléments sur le système de
fichiers par défaut, et `lock.factory` prend le magasin que l'application donne au composant Lock, comme `LOCK_DSN` dans
la recette de Symfony : quand les *workers* de la planification tournent sur plusieurs hôtes, donnez-leur un pool et un
magasin de verrous partagés, comme Redis ou une base de données, sinon chaque hôte garde son propre état et son propre
verrou. Un verrou empêche seulement deux *workers* d'envoyer la même exécution : un message que Messenger livre de
nouveau après un échec atteint quand même le *handler* une deuxième fois.

## Les recettes du kit

Les gabarits dessinent leurs parties avec les recettes `Table`, `Field`, `Input`, `Select` et `Button` du kit PHIL
UX, installées par le Symfony UX Toolkit :

```sh
for recipe in table field input select button; do
    php bin/console ux:install $recipe --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle
done
```
Le bundle les nomme d'après le sous-répertoire des composants de la configuration du Toolkit ; `kit_subdirectory` le lui
dit là où le Toolkit n'est pas installé. La recette Celebration n'est nécessaire que pour remplir le bloc `celebration`,
comme le montre [Pages et gabarits](pages.md#la-célébration).
