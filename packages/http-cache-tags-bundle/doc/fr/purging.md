<!-- phil-dev source-sha256=274369443f67080f98f59c3ccacda4ec1d5cd4030a34e4dac6f9965c32ba88d8 -->
# Purge

`Invalidator::invalidate('menu')` recueille des étiquettes à purger ; elles sont purgées une seule fois, chaque
étiquette une seule fois, à la fin :

| Où | Quand |
|---|---|
| D'une requête | `kernel.terminate`, une fois la réponse envoyée |
| D'une commande | `console.terminate` |
| Du message d'un worker de Messenger | `WorkerMessageHandledEvent` ou `WorkerMessageFailedEvent` : une page qu'une tâche asynchrone modifie, une publication que `phil/scheduled-transitions-bundle` exécute depuis Symfony Scheduler, est purgée dès que le message est traité, pas quand le worker s'arrête |

## Quand une entité change

Un `CacheTagResolver` nomme les étiquettes des réponses qui affichent une entité ; avec la configuration automatique, le
bundle le trouve. Avec `invalidate_entities`, chaque entité qu'un flush de Doctrine insère, met à jour ou supprime est
passée aux résolveurs.

```php
final class PageTags implements CacheTagResolver
{
    public function tagsFor(object $entity): iterable
    {
        return $entity instanceof Page ? ['page:'.$entity->id, 'page-list'] : [];
    }
}
```

`Invalidator::invalidateEntity($entity)` fait la même chose pour un objet qui ne passe pas par un flush.

## Quand une publication ou un retrait était planifié

Une page publiée à neuf heures, ou retirée à minuit, change sans flush : rien ne purge la liste qui l'affiche désormais,
ou l'affiche encore. Un service `ScheduledChanges` donne les entités dont la publication ou le retrait est tombé dans
une fenêtre ; avec la configuration automatique, le bundle le trouve. `phil:http-cache-tags:purge-scheduled` interroge
chacun d'eux sur les cinq dernières minutes, passe chaque entité aux résolveurs et purge leurs étiquettes.

```php
final readonly class ScheduledPages implements ScheduledChanges
{
    public function changedBetween(DateTimeImmutable $since, DateTimeImmutable $until): iterable
    {
        return $this->pages->publishedOrWithdrawnBetween($since, $until);   // after $since, up to $until included
    }
}
```

Lancez la commande chaque minute, depuis Symfony Scheduler ou cron. La fenêtre, `--window=300` secondes par défaut, de
60 à 86 400, dépasse exprès le temps entre deux exécutions : une exécution en retard ne manque alors rien, et une
étiquette purgée deux fois coûte un appel de plus. Après un arrêt, la fenêtre remonte à la dernière exécution dont le
cache a accepté la purge, jusqu'à un jour : ce moment est gardé dans `cache.app`, par le `PurgeCursor`. Après un arrêt
de plus d'un jour, que la commande signale, videz le cache HTTP. Si `cache.app` a été vidé entre-temps, videz aussi le
cache HTTP, ou lancez une fois la commande avec un `--window` aussi long que l'arrêt, 86 400 au plus. Sans service
`ScheduledChanges`, la commande dit qu'il n'y en a aucun.

La commande lit l'heure de l'horloge PSR-20 du conteneur,
`symfony/clock`, et demande `symfony/console`.

```php
#[AsCronTask('* * * * *')]   // on the command's class, with Symfony Scheduler
```

La page qui affiche l'entité elle-même expire à l'heure sans la commande quand son gabarit dit quand elle change,
`{{ cache_changes_at(page.unpublishAt) }}` : voir [Durée et variantes](variants.md).

## Les caches

| Purgeur | Ce qu'il envoie |
|---|---|
| `VarnishPurger` | Une requête `PURGE` à chaque Varnish, avec les étiquettes dans `xkey-purge`, séparées par des espaces, pour le module xkey |
| `CloudflarePurger` | `POST /zones/{zone}/purge_cache` avec `{"tags": […]}`, cent étiquettes par appel, avec le jeton d'API |

Avec `xkey-softpurge`, Varnish peut encore servir l'ancienne page pendant qu'il demande la nouvelle, tant que dure son
délai de grâce. Cela vaut pour toutes les étiquettes, page retirée ou supprimée comprise. Gardez `xkey-purge` quand un
contenu retiré doit disparaître tout de suite.

Chaque Varnish est purgé, et chaque appel à Cloudflare est fait, même quand l'un échoue. Une réponse de 400 ou plus, ou
un cache injoignable, donne alors une seule `PurgeFailed` qui nomme chaque échec, avec l'erreur de transport comme
exception précédente : ces réponses restent périmées jusqu'à leur expiration. `InvalidationFlushListener` la journalise
comme erreur, sur le canal `http_cache`, avec le `logger` du conteneur, pour qu'une réponse déjà envoyée ou un worker
poursuive son travail ; sans journaliseur, elle est lancée.
