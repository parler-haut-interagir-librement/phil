<!-- phil-dev source-sha256=5dbc460b1d76ef6be9dd1c3cbfca5c312a8557d8c55dd94be2aceaa4907cc55e -->
# Règles et état

## La règle d'un genre

```php
use Phil\ContentExpiry\Rule\ExpiryRule;
use Phil\ContentExpiry\Rule\ExpiryRules;

$rules = new ExpiryRules(
    new ExpiryRule('article', datedAfterDays: 730),
    new ExpiryRule('procedure', reviewEveryDays: 180, remindDaysBefore: 14),
    new ExpiryRule('job_offer', expiresAfterDays: 60, action: 'unpublish'),
);
```

| Réglage | Effet | Par défaut |
|---|---|---|
| `datedAfterDays` | À partir de cet âge, les lecteurs apprennent que le contenu peut être dépassé | Jamais |
| `reviewEveryDays` | Combien de temps vaut une vérification | Aucune vérification |
| `remindDaysBefore` | Combien de temps avant sa fin le responsable reçoit un rappel, de 0 à 365 | 14 |
| `expiresAfterDays` | La durée de vie d'un contenu sans date d'expiration à lui, à partir du moment où il est suivi | Aucune |
| `action`, `target` | Ce qui se passe à la date d'expiration, et ce que l'action demande | `mark` |

Un délai va de 1 à 36 500 jours de 24 heures. Un genre sans règle n'a pas de délai ; ses contenus peuvent tout de même
avoir un responsable, un embargo et une date d'expiration.

Un contenu dont le genre a une règle est suivi dès sa première publication, par `TrackPublishedContent`, ou par la
commande avec `--track`. Un contenu sans adresse n'annonce pas sa publication : quand un genre en a, lancez la commande
avec `--track` chaque jour. Changer une règle change l'âge aussitôt. Les dates déjà fixées restent jusqu'à la prochaine
vérification.

## L'âge

L'âge compte à partir de la dernière publication, ou de la dernière vérification si elle est plus récente : une page
que quelqu'un vient de vérifier n'est pas dépassée parce qu'elle est vieille. Publier une petite correction rajeunit
aussi un contenu.

## L'état

`Freshness::of()` donne l'état d'un contenu dans une langue, `ofLanguages()` celui de chacune de ses langues. C'est le
plus pressant qui est retenu :

| État | Quand |
|---|---|
| `embargoed` | Son embargo n'est pas fini |
| `expired` | Sa date d'expiration est venue, même si son action n'est pas encore appliquée |
| `unverified` | Sa vérification est échue, ou n'est jamais venue à temps |
| `review_due` | Sa vérification arrive bientôt à échéance |
| `dated` | Il est assez ancien pour que les lecteurs l'apprennent |
| `current` | Rien de cela |

L'état dit aussi si le contenu est en ligne, son âge, et si une autre version est en ligne que celle qui a été vérifiée.
`warnsReaders()` est vrai pour un contenu expiré, non vérifié ou ancien.
