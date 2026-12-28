<!-- phil-dev source-sha256=ce2511cd55181b3154ff7c613e25abee92e1294216a17b14994d13bb290a61be -->
# Référence

Chaque type public du paquet, avec son rôle. Les noms sont sous `Phil\MenuBuilderUi\`.

| Type | Rôle |
|---|---|
| `Application\StoredMenu` | Un menu qu'on modifie, affiché par `phil/menu-bundle` |
| `Application\MenuEditor` | Ouvre un menu, le vérifie, l'enregistre, le remet par défaut |
| `Application\MenuDraft` | Un menu ouvert : son plan et sa révision |
| `Application\StartingOutline` | Le menu par défaut sous forme de plan |
| `Application\OutlineItems` | Les éléments de `phil/menu-bundle` pour un plan, dans une langue |
| `Application\Destinations` | Les destinations de tous les fournisseurs |
| `Application\DestinationChoices` | Celles que l'éditeur affiche, et s'il y en a d'autres |
| `Application\FixedDestinations` | Des destinations écrites dans la configuration |
| `Application\Contract\DestinationProvider` | Les endroits de l'application où un menu peut mener |
| `Application\Contract\MenuAccess` | Qui peut modifier un menu |
| `Application\Event\MenuSaved` | Un menu a été enregistré |
| `Application\Event\MenuReset` | Un menu a été remis par défaut |
| `Domain\ValueObject\MenuOutline` | Les éléments d'un menu de haut en bas, et leurs déplacements |
| `Domain\ValueObject\OutlineEntry` | Un élément : sa clé, sa profondeur, ses libellés, sa destination |
| `Domain\ValueObject\EntryPlace` | Sa position, son niveau, et l'élément qui le contient |
| `Domain\ValueObject\EntryProblem` | Ce qui est à corriger dans un élément |
| `Domain\ValueObject\Destination` | Une route ou une adresse, avec son identifiant et son titre |
| `Domain\Enum\Move` | Monter, descendre, entrer, sortir |
| `Domain\Model\StoredOutline` | La ligne d'un menu |
| `Domain\Repository\OutlineRepository` | Garde les plans |
| `Domain\Exception\MenuBuilderException` | Ce que le paquet refuse, avec un message à traduire |
| `Domain\Exception\InvalidOutline` | Un élément, un plan ou une destination qui ne peut pas être |
| `Domain\Exception\MenuRefused` | Des éléments à corriger avant d'enregistrer |
| `Domain\Exception\MenuConflict` | Quelqu'un d'autre a enregistré le menu entre-temps |
| `Infrastructure\Doctrine\BinaryKeysListener` | Les identifiants en `utf8mb4_bin` sur MySQL et MariaDB, à l'événement `loadClassMetadata` de l'ORM. |
| `Infrastructure\Doctrine\DoctrineOutlineRepository` | Les plans avec Doctrine |
| `Infrastructure\Security\SecurityMenuAccess` | Demande à la sécurité de Symfony |
| `Infrastructure\Http\MenuBuilderController` | Les pages |
