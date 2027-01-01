<!-- phil-dev source-sha256=401e07aed4c49c15c91d64915b4ea0c4d7b5e315079e0a0227e6da5a3e1a9790 -->
# Installation

```sh
composer require phil/newsletter-bundle
```

Le bundle exige PHP 8.5 ou une version plus récente, Symfony 8.2.2 ou une version plus récente avec FrameworkBundle,
TwigBundle, le mailer, Messenger, le planificateur, le limiteur de débit, la protection CSRF et SecurityBundle, Twig
3.30 ou une version plus récente et une connexion Doctrine DBAL 4.5.

Avec Symfony Flex, la recette enregistre le bundle, écrit `config/packages/phil_newsletter.yaml` avec l'adresse de base
du site et un profil d'expéditeur, importe les routes sous `/newsletter` dans `config/routes/phil_newsletter.yaml` et
ajoute `NEWSLETTER_SECRET` à `.env`, vide : donnez-lui une valeur aléatoire de 32 octets ou plus, hors du dépôt — un
secret Symfony, `.env.local` ou l'environnement du serveur :

```sh
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
php bin/console secrets:set NEWSLETTER_SECRET
```

Le bundle refuse une clé de moins de 16 octets — une clé vide comprise — et une clé qui commence par `change-me` ou
`changeme`, les substituts qu'emploient les exemples : le premier service qui signe un lien, étiquette une adresse VERP
ou hache une adresse supprimée échoue avec `LinkRefused`. Sans Flex, enregistrez le bundle :

```php
// config/bundles.php
Phil\NewsletterBundle\PhilNewsletterBundle::class => ['all' => true],
```

puis écrivez sa configuration (voir [Configuration](configuration.md)) et importez ses routes.

## Les routes

```yaml
# config/routes/phil_newsletter.yaml
phil_newsletter:
    resource: '@PhilNewsletterBundle/config/routes.php'
    prefix: /newsletter
```

| Route | Chemin | Ce que c'est |
|---|---|---|
| `phil_newsletter_subscribe` | `/subscribe/{list}` | Le formulaire d'abonnement d'une liste, par sa clé |
| `phil_newsletter_confirm` | `/confirm/{token}` | La confirmation d'une double confirmation |
| `phil_newsletter_unsubscribe` | `/unsubscribe/{token}` | La désinscription, et le `POST` en un clic du client de courriel |
| `phil_newsletter_preferences` | `/preferences/{token}` | Le centre de préférences |
| `phil_newsletter_click` | `/c/{token}` | Un lien suivi |
| `phil_newsletter_preview` | `/preview` | L'aperçu de l'éditeur Markdown, pour le rôle configuré |

## Les tables

`NewsletterSchema::configure()` ajoute les tables à un schéma. Avec l'ORM, `NewsletterSchemaListener`, enregistré sur
son événement `postGenerateSchema` quand DoctrineBundle est là, les ajoute au schéma qu'il génère, et
`doctrine:migrations:diff` écrit la migration, et celle de chaque version suivante. Voir [Stockage](storage.md).

## Les approbateurs

Une campagne part une fois qu'un utilisateur de `ROLE_NEWSLETTER_APPROVER` l'a approuvée. Donnez le rôle aux personnes
qui approuvent, dans la sécurité de l'application :

```yaml
# config/packages/security.yaml
security:
    role_hierarchy:
        ROLE_EDITOR_IN_CHIEF: [ROLE_NEWSLETTER_APPROVER]
```

`approval.role` nomme un autre rôle, `approval.four_eyes` exige un approbateur autre que l'auteur, et
`approval.required: false` envoie sans approbation. Voir [Campagnes](campaigns.md#approbation).

## Les *workers*

Acheminez les messages de l'infolettre vers un transport asynchrone, et consommez-le avec la planification
`newsletter` :

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        transports:
            newsletter: '%env(MESSENGER_TRANSPORT_DSN)%'
        routing:
            'Phil\NewsletterBundle\Application\Message\SendCampaign': newsletter
            'Phil\NewsletterBundle\Application\Message\SendDelivery': newsletter
            'Phil\NewsletterBundle\Application\Message\SendConfirmation': newsletter
            'Phil\NewsletterBundle\Application\Message\FetchBounces': newsletter
            'Phil\NewsletterBundle\Application\Message\DeliverAudienceWebhook': newsletter
```

```sh
php bin/console messenger:consume newsletter scheduler_newsletter
```

Un transport dont les délais sont courts convient — un message qui attend la prochaine ouverture d'une fenêtre d'envoi
peut attendre des jours : l'envoi reste en file, et un message ultérieur le reprend.

Les gestionnaires de `SendDelivery` et de `SendConfirmation` envoient par les transports de Symfony Mailer
(`mailer.transports`), jamais par `MailerInterface` : ils s'exécutent déjà dans un *worker*, et avec `SendEmailMessage`
acheminé vers un transport, chaque courriel attendrait dans une seconde file avec l'adresse de l'abonné et son lien
signé de confirmation ou de désabonnement. Par les transports, ces messages ne portent que des identifiants, et un refus
du transport fait échouer le gestionnaire : Messenger le voit et retente le message, une livraison étant entre-temps
marquée en échec. Le `X-Transport` du profil d'expéditeur, le rythme de `SendThrottle`, `List-Unsubscribe` et
`List-Unsubscribe-Post` s'appliquent comme avant, tout comme la configuration du mailer — `envelope`, `headers`.

Acheminer `SendEmailMessage` reste le choix de l'application pour ses propres courriels. Celle qui le fait garde des
renseignements personnels dans son transport Messenger et dans sa file des échecs : il lui faut une règle de
conservation pour la file des échecs — `messenger:failed:show` pour regarder, `messenger:failed:remove` pour purger — et
un mot dans sa politique de confidentialité.

### Exécuter les *workers*

Une campagne met en file un `SendDelivery` par destinataire, et un abonné qui vient de s'inscrire attend
`SendConfirmation`. Donnez aux confirmations un transport à part, pour qu'une campagne de cinquante mille livraisons ne
retarde jamais le courriel qu'un abonné attend :

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        transports:
            newsletter: '%env(MESSENGER_TRANSPORT_DSN)%'
            newsletter_confirmation: '%env(NEWSLETTER_CONFIRMATION_TRANSPORT_DSN)%'
        routing:
            'Phil\NewsletterBundle\Application\Message\SendConfirmation': newsletter_confirmation
            # the other messages stay on newsletter
```

```sh
php bin/console messenger:consume newsletter_confirmation --time-limit=3600
php bin/console messenger:consume newsletter scheduler_newsletter --time-limit=3600
```

`NEWSLETTER_CONFIRMATION_TRANSPORT_DSN` nomme une autre file du même serveur, comme
`doctrine://default?queue_name=newsletter_confirmation`, ou un serveur à part.

Une campagne met ses messages en file par lots de 500 (`BatchDispatcher`), en une requête par lot sur les transports
qui envoient plusieurs messages à la fois : Doctrine, Redis, AMQP et Amazon SQS. Sur Doctrine et SQLite, 2 500 messages
prennent environ 50 ms par lots contre environ 1 s un à un (`QueueingBench`). Un autre transport les reçoit un à un,
comme avant.

Pour envoyer une campagne plus vite, lancez plusieurs *workers* sur `newsletter` plutôt que
`messenger:consume --concurrency` : une livraison est un travail court, un courriel remis au transport du mailer, et
avec des messages aussi courts, le processus parent de `--concurrency`, qui prend chaque message du transport et le
confie à un enfant, devient l'étape la plus lente. Le rythme de `SendThrottle` tient d'un *worker* à l'autre, puisqu'il
compte dans le bassin de `rate_limiter_storage`, que tous les *workers* partagent.
Les *workers* ajoutés consomment `newsletter` seul ; un seul *worker* garde `scheduler_newsletter`, pour que chaque
tic de l'horaire soit traité une fois.

Un *worker* vérifie `--time-limit` entre les messages et n'arrête jamais un message en cours : fixez-le plus long que le
gestionnaire le plus lent, pour qu'un *worker* ne redémarre pas après presque chaque message.

### Un message traité deux fois

Messenger livre un message au moins une fois : un *worker* arrêté avant d'acquitter un message le passe à un autre, sur
Doctrine et Redis une fois `redeliver_timeout` écoulé, tout de suite sur RabbitMQ, où les deux peuvent tourner
ensemble. Chaque *handler* du paquet le supporte :

| Message | Traité deux fois |
|---|---|
| `SendCampaign` | Chaque envoi est créé une seule fois, sous un identifiant tiré de la campagne et de l'abonné : un second passage sur une campagne envoyée ne met rien en file ; sur une exécution encore en cours de mise en file, il remet en file les envois qui restent à faire, que `SendDelivery` envoie une seule fois |
| `SendDelivery` | L'envoi est réservé avant d'être fait : un seul *worker* l'envoie |
| `DeliverAudienceWebhook` | Chaque tentative d'un événement porte le même `webhook-id`, par lequel le destinataire écarte un doublon |
| `FetchBounces` | Lue sous le verrou `phil_newsletter.bounce_mailbox` : un second lecteur ne traite rien, plutôt que de compter deux fois chaque rebond temporaire |
| `SendConfirmation` | Envoyée sous un verrou de son abonnement : de deux *workers* en même temps, l'un n'envoie rien ; l'abonnement garde le moment du départ du courriel, et un message livré de nouveau ensuite n'envoie rien jusqu'à ce que la personne s'abonne de nouveau |
| `DispatchDueCampaigns` | Une campagne que personne ne met en file est redemandée une fois par quart d'heure, qui que ce soit qui la demande. Un message dont le *worker* s'est arrêté est clos une seule fois. Une campagne lancée n'est plus due ; de deux *workers* en même temps, le second ne peut pas créer la même exécution d'envoi, échoue, et trouve la campagne lancée à sa nouvelle tentative |

Les deux verrous viennent de `lock.factory` quand l'application le définit, sans attente : installez `symfony/lock`, et
donnez-lui un stockage que tous les *workers* partagent, comme Redis ou la base de données, quand ils tournent sur
plusieurs hôtes. Fixez le `redeliver_timeout` du transport `newsletter` au-dessus du plus long `SendCampaign`, qui
résout tout le segment avant son dernier lot.

### L'état de la planification

Le bundle ajoute en tête `stateful: true` et `process_only_last_missed_run: true` à `scheduler.schedules.newsletter`. La
planification garde sa dernière exécution dans le pool `cache.scheduler`, bâti sur `cache.app`, pour qu'un *worker* qui
redémarre reprenne où le précédent s'est arrêté, et, quand le service `lock.factory` existe, elle tourne sous le verrou
`scheduler_newsletter`, dans un seul *worker* à la fois. Après un arrêt, les tops manqués entre-temps ne font qu'un
message de chaque sorte : un top lance chaque campagne due et lit toute la boîte des rebonds quand il tourne.

Les options de l'application passent par-dessus celles-ci, par exemple :

```yaml
# config/packages/scheduler.yaml
scheduler:
    schedules:
        newsletter:
            cache_pool: cache.shared        # a pool every host reads
            lock_factory: app.lock_factory  # a lock store every host shares
```

`stateful: false`, sans `lock_factory`, retire l'état et le verrou. `cache.app` garde ses éléments sur le système de
fichiers par défaut, et `lock.factory` prend le magasin que l'application donne au composant Lock, comme `LOCK_DSN` dans
la recette de Symfony : quand les *workers* de la planification tournent sur plusieurs hôtes, donnez-leur un pool et un
magasin de verrous partagés, comme Redis ou une base de données, sinon chaque hôte garde son propre état et son propre
verrou. Un verrou empêche seulement deux *workers* d'envoyer la même exécution : un message que Messenger livre de
nouveau après un échec atteint quand même le *handler* une deuxième fois.

## L'éditeur Markdown

Avec AssetMapper, le bundle ajoute son contrôleur Stimulus sous `@phil/newsletter-bundle` ; activez-le dans
`assets/controllers.json`, puis incluez l'éditeur dans un formulaire. Voir [Campagnes](campaigns.md#léditeur-markdown).
