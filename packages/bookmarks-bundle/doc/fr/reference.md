<!-- phil-dev source-sha256=ea050cca24e595eaa121e0ea8b1f6a3261166b59f2838d49f26e5d0eabe8c864 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\BookmarksBundle\PhilBookmarksBundle` | Le bundle : sa configuration `phil_bookmarks` et ses services. |
| `Phil\BookmarksBundle\Application\Bookmarks` | Les signets d'un membre : ajouter, retirer, basculer, obtenir, trouver, parmi, lister, compter, annoter, rappeler, ranger ; la limite, et si un membre peut mettre une cible en signet. Service public. |
| `Phil\BookmarksBundle\Application\BookmarkLists` | Les listes d'un membre : créer, renommer, supprimer, obtenir, lister, partager, cesser de partager, lire une liste partagée ; la limite. Service public. |
| `Phil\BookmarksBundle\Application\BookmarkFiles` | Les fichiers de signets Netscape d'un membre : aperçu, import, export, ce que l'export laisse de côté. Service public. |
| `Phil\BookmarksBundle\Application\Netscape\NetscapeReader` | Lit les liens d'un fichier de signets Netscape, leurs notes et leurs dossiers. |
| `Phil\BookmarksBundle\Application\Netscape\NetscapeWriter` | Écrit des liens en fichier de signets Netscape. |
| `Phil\BookmarksBundle\Application\Netscape\NetscapeEntry` | Un lien d'un fichier : adresse, titre, note, dossiers, date, confidentialité, étiquettes. |
| `Phil\BookmarksBundle\Application\Netscape\ExportOmissions` | Ce que le fichier d'un membre laisse de côté : les signets sans adresse, et les rappels. |
| `Phil\BookmarksBundle\Application\Netscape\ImportPreview` | Ce que fait un import : chaque lien avec son résultat, et les listes qu'il crée. |
| `Phil\BookmarksBundle\Application\Netscape\ImportRow` | Un lien tel que l'import le traite : statut, cible, libellé, note, liste. |
| `Phil\BookmarksBundle\Application\Netscape\ImportStatus` | Ce que l'import fait d'un lien : `new`, `kept`, `repeated`, `unlinked`, `refused`. |
| `Phil\BookmarksBundle\Application\Contract\TargetLinksInterface` | Entre les adresses d'un fichier et les cibles de l'application. |
| `Phil\BookmarksBundle\Application\Reminders` | Envoie les rappels dus par lots bornés. Service public. |
| `Phil\BookmarksBundle\Application\BookmarkMaintenance` | Cibles retirées et renommées, export et effacement d'un membre. Service public. |
| `Phil\BookmarksBundle\Application\SharedList` | Une liste telle que la montre son lien secret : nom et signets. |
| `Phil\BookmarksBundle\Application\SharedBookmark` | Un signet d'une liste partagée : cible, libellé, date. |
| `Phil\BookmarksBundle\Application\Contract\TargetPolicyInterface` | Qui met une cible en signet, qui la voit dans une liste partagée. |
| `Phil\BookmarksBundle\Domain\ValueObject\Target` | Une cible : un type et un identifiant, et sa clé `type:id`. |
| `Phil\BookmarksBundle\Domain\Model\Bookmark` | Le signet d'un membre : cible, libellé, note, liste, rappel, retrait de sa cible. Entité `phil_bookmark`. |
| `Phil\BookmarksBundle\Domain\Model\BookmarkList` | La liste nommée d'un membre et l'empreinte de son lien partagé. Entité `phil_bookmark_list`. |
| `Phil\BookmarksBundle\Domain\Contract\BookmarkRepositoryInterface` | Où les signets et les listes sont gardés. |
| `Phil\BookmarksBundle\Domain\Identifier` | Les règles et les bornes des valeurs que garde le paquet. |
| `Phil\BookmarksBundle\Domain\Event\BookmarkAdded` | Un membre a mis en signet une cible qu'il ne gardait pas encore. |
| `Phil\BookmarksBundle\Domain\Event\BookmarkRemoved` | Un membre a retiré un signet. |
| `Phil\BookmarksBundle\Domain\Event\BookmarkReminderDue` | Un rappel est dû. |
| `Phil\BookmarksBundle\Domain\Exception\BookmarksExceptionInterface` | Toutes les exceptions du paquet. |
| `Phil\BookmarksBundle\Domain\Exception\InvalidBookmark` | Une valeur enfreint les règles du paquet. |
| `Phil\BookmarksBundle\Domain\Exception\BookmarkNotFound` | Aucun signet du membre par cet identifiant. |
| `Phil\BookmarksBundle\Domain\Exception\ListNotFound` | Aucune liste du membre par cet identifiant, ou aucune liste partagée par ce lien. |
| `Phil\BookmarksBundle\Domain\Exception\ListNameTaken` | Le membre a une liste de ce nom. |
| `Phil\BookmarksBundle\Domain\Exception\LimitReached` | Le membre garde autant de signets ou de listes que permis. |
| `Phil\BookmarksBundle\Domain\Exception\TargetNotAllowed` | Le type n'est pas mis en signet, ou la politique refuse. |
| `Phil\BookmarksBundle\Infrastructure\Doctrine\DoctrineBookmarkRepository` | Le magasin dans Doctrine. |
| `Phil\BookmarksBundle\Infrastructure\Doctrine\BinaryKeysListener` | Les identifiants en `utf8mb4_bin` sur MySQL et MariaDB, à l'événement `loadClassMetadata` de l'ORM. |
| `Phil\BookmarksBundle\Infrastructure\Memory\InMemoryBookmarkRepository` | Le magasin en mémoire, pour les tests. |
| `Phil\BookmarksBundle\Infrastructure\Policy\OpenTargetPolicy` | La politique par défaut : toute cible ouverte à tout le monde. |
| `Phil\BookmarksBundle\Infrastructure\Links\LinkTargets` | Les liens par défaut : une adresse web est sa propre cible, du type `link`. |
| `Phil\BookmarksBundle\Infrastructure\Privacy\BookmarksPrivacy` | Avec `phil/privacy-bundle` : l'export et l'effacement d'un membre, module `bookmarks`. |
| `Phil\BookmarksBundle\Infrastructure\Console\RemindCommand` | La commande `phil:bookmarks:remind`. |
