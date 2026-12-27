<!-- phil-dev source-sha256=1020bfb9a1a6a5726abf098260eafa84129beebe778401b10e04edaafe7729eb -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Décider qui lit, crée, modifie, déplace, supprime et protège | Implémentez `WikiPolicyInterface` et nommez-la dans `policy` |
| Donner les adresses des pages au rendu des liens | Implémentez `PageUrlsInterface` et nommez-la dans `page_urls`, ou nommez deux routes dans `routes` |
| Protéger des pages par niveau, avec un motif et une fin | Activez `page_protection` et protégez par `phil/page-protection`, voir [Protection des pages](page-protection.md) ; donnez les niveaux d'un membre par `page_protection.viewers` |
| Afficher les pages | Affichez les gabarits de `@PhilWiki` depuis vos contrôleurs, voir [Gabarits](templates.md), ou écrivez les vôtres |
| Garder les pages ailleurs | Implémentez `WikiRepositoryInterface` et faites-en l'alias de votre service ; implémentez aussi `PageLockInterface` quand plusieurs processus enregistrent les pages |
| Réagir à un changement | Écoutez `PageCreated`, `PageRevised`, `PageMoved`, `PageProtected` ou `PageDeleted` |
| Enregistrer les blocs d'autres ressources de `phil/edit-lock-bundle` | Nommez leur magasin de blocs dans `edit_lock.next` |
| Lire le texte d'autres types de blocs | Employez les clés `text`, `content`, `caption`, `title` ou `message` dans leurs données |

## La politique

```php
final readonly class CoursePolicy implements WikiPolicyInterface
{
    public function allows(WikiAction $action, ?string $member, string $wiki, ?Page $page = null): bool
    {
        // $member is null for a visitor, who only ever reads; $page is the page about to be created, not saved yet,
        // when creating, and null when listing
    }
}
```

Elle est appelée à chaque requête et ne garde aucun état entre les appels. Un visiteur se voit refuser toute action
sauf la lecture, quoi que réponde la politique.

## Les événements

Les événements ne portent que des identifiants, pour qu'un écouteur lise ce dont il a besoin, et qu'un message
Messenger bâti sur l'un d'eux ne porte aucun contenu.
