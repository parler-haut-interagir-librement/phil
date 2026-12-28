<!-- phil-dev source-sha256=c5af08ee14dc5343eab73fcb61a38d6f6545983a35f05d5e55e6e2fcecdee30d -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension ne sont stables qu'à partir de sa version 1.0. D'ici là, une version
mineure peut les modifier, et son CHANGELOG dit comment.

| Pour | Faire |
|---|---|
| Donner les droits d'une personne | Implémenter `Phil\ContentAccess\Entitlement\Entitlements` ; l'autoconfiguration l'étiquette `phil_content_access.entitlements` |
| Laisser une règle lire les faits de l'application sur un contenu | Implémenter `Application\Contract\ContentFacts` ; l'autoconfiguration l'étiquette `phil_content_access.facts` |
| Ajouter une condition qu'une règle peut nommer | Implémenter `Phil\Rules\Type\ConditionType` et l'étiqueter `phil_content_access.condition_type` |
| Dire qui est un utilisateur | Implémenter `Infrastructure\Security\AccessSubject` sur la classe de l'utilisateur |
| Décider pour un autre visiteur | Passer un `Viewer` à `ContentAccess::decide()` |
| Remplacer le visiteur de la requête | Faire pointer l'alias `Application\Contract\ViewerProvider` vers votre propre service |
| Oublier les droits d'une personne au sein d'une requête | Appeler `RequestEntitlements::forget()` après les avoir changés |

Chaque implémentation ne garde rien d'une requête à l'autre, de sorte qu'une seule instance sert toutes les requêtes
d'un *worker*.

## Sources de droits

Chaque service étiqueté `phil_content_access.entitlements` est lu, dans l'ordre des étiquettes, réuni dans un
`ChainEntitlements`, et enveloppé dans `RequestEntitlements`, qui garde les droits d'une personne pendant la durée d'une
requête et qui est étiqueté `kernel.reset`. Une source lit donc sa base de données au plus une fois par personne et par
requête, même pour une page qui liste beaucoup de contenus.

Une application qui change les droits d'une personne au sein d'une requête — un achat confirmé, une inscription
acceptée — appelle `RequestEntitlements::forget($subject)` avant de décider de nouveau.

## Faits de l'application

```php
use Phil\ContentAccess\Viewer;
use Phil\ContentAccessBundle\Application\Contract\ContentFacts;
use Phil\ContentAccessBundle\Application\Contract\ProtectedContent;

final readonly class LessonFacts implements ContentFacts
{
    public function __construct(private Progress $progress)
    {
    }

    public function supports(ProtectedContent $content): bool
    {
        return $content instanceof Lesson;
    }

    public function factsFor(ProtectedContent $content, Viewer $viewer): array
    {
        \assert($content instanceof Lesson);

        return [
            'lesson.previous_done' => fn (): ?bool => null === $viewer->id ? null : $this->progress->completed($viewer->id, $content->previous),
        ];
    }
}
```

Une règle lit le fait avec les comparaisons génériques, comme `{"type": "fact.equals", "operands": {"fact":
"lesson.previous_done", "value": true}}`. Un fait qui coûte une lecture est une fermeture : la règle ne l'appelle que
lorsqu'une condition le demande. Les fournisseurs ne sont sollicités que pour un contenu qui n'est pas public à cet
instant.

## Types de condition

Un service qui implémente `ConditionType` et qui est étiqueté `phil_content_access.condition_type` rejoint le registre
que le lecteur de politiques et la commande utilisent, après les comparaisons génériques et avant les quatre types
d'accès. Son nom est unique : un nom déjà enregistré lève `InvalidConditionType` à la première construction du
registre. L'étiquette n'est jamais ajoutée par l'autoconfiguration, puisqu'un même type peut servir les règles d'un
autre paquet.

## Abonnements

Quand phil/commerce-subscription-bundle est activé et que `subscriptions` vaut true, `SubscriptionEntitlements` lit
`FeatureAccess` et donne chaque fonctionnalité comme un droit de la source `subscription`. `FeatureAccess` dit quelles
fonctionnalités une personne détient maintenant, pas depuis quand : chaque droit commence au début du jour courant, en
UTC, et n'a pas de fin, de sorte qu'une condition `access.feature` dont `after_days` dépasse zéro ne s'ouvre jamais sur
un abonnement, et une condition avec `for_days` ne se ferme jamais tant que l'abonnement donne la fonctionnalité. Une
ouverture selon l'ancienneté lit une source qui connaît le début, comme les inscriptions de l'application.
