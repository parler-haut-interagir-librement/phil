<!-- phil-dev source-sha256=ec279d9dd91ae2553bd04122b362dace8e1194fbe2396c79911a0211a79e44b9 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Dire qui met une cible en signet et qui la voit | Implémentez `TargetPolicyInterface` et nommez le service dans `phil_bookmarks.policy` |
| Mener les adresses d'un fichier de signets à vos cibles | Implémentez `TargetLinksInterface` et nommez le service dans `phil_bookmarks.links`, voir [Fichiers de signets](bookmark-files.md) |
| Afficher les pages | Affichez les gabarits de `@PhilBookmarks` depuis vos contrôleurs, voir [Gabarits](templates.md), ou écrivez les vôtres |
| Garder les signets ailleurs | Implémentez `BookmarkRepositoryInterface` et créez un alias vers votre service |
| Prévenir un membre d'un rappel | Écoutez `BookmarkReminderDue` |
| Suivre les signets | Écoutez `BookmarkAdded` et `BookmarkRemoved` |

## La politique

```php
use Phil\BookmarksBundle\Application\Contract\TargetPolicyInterface;
use Phil\BookmarksBundle\Domain\ValueObject\Target;

final readonly class CoursePolicy implements TargetPolicyInterface
{
    public function canBookmark(string $member, Target $target): bool
    {
        return $this->courses->canRead($member, $target->type, $target->id);
    }

    public function canSee(?string $viewer, Target $target): bool
    {
        return null !== $viewer && $this->courses->canRead($viewer, $target->type, $target->id);
    }
}
```

`canBookmark()` est demandé à chaque `add()`, même pour une cible que le membre garde déjà. `canSee()` est demandé pour
chaque signet d'une liste partagée, avec null pour un visiteur qui n'est pas connecté. `OpenTargetPolicy`, par défaut,
répond oui aux deux.

## Les événements

Les événements sont des événements PSR-14 qui ne portent que des identifiants — le signet, le membre, le type et
l'identifiant de la cible —, envoyés quand un répartiteur d'événements est enregistré :

| Événement | Quand |
|---|---|
| `BookmarkAdded` | Un membre a mis en signet une cible qu'il ne gardait pas encore ; pas pour une cible déjà gardée. |
| `BookmarkRemoved` | Un membre a retiré un signet, par `remove()` ou `toggle()`. |
| `BookmarkReminderDue` | Un rappel est dû, après que son lot a été sauvé comme envoyé. |

## Le magasin

`BookmarkRepositoryInterface` garde les signets et les listes ; `DoctrineBookmarkRepository` et
`InMemoryBookmarkRepository` passent le même contrat de tests. Un magasin sauve chaque écriture quand sa méthode rend,
ou quand le `transactional()` le plus extérieur rend, et reste utilisable après un refus levé dans une transaction.
