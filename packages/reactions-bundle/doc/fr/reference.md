<!-- phil-dev source-sha256=8d557175cb64641ae8e415c2033f3f5d8ea5ab555e4d6a7e96131cade7b7a9ac -->
# Référence

| Type ou fichier | Rôle |
|---|---|
| `PhilReactionsBundle` | Le bundle, sa configuration et ce qu'il ajoute en tête |
| `Domain\Model\Reaction` | Une réaction d'un membre à un contenu, la vérification d'un identifiant de membre, et la table `phil_reaction` |
| `Domain\Repository\ReactionRepository` | Le port du stockage |
| `Domain\ValueObject\ReactionDefinition` | Une réaction qu'offre un site |
| `Domain\ValueObject\ReactionGroup` | Les réactions d'une source |
| `Domain\ValueObject\ReactionVisibility` | Qui voit quoi |
| `Domain\Status\Audience` | Tout le monde, les membres ou personne |
| `Domain\Exception\ReactionsException` | Chaque exception du bundle |
| `Domain\Exception\InvalidReaction`, `AlreadyReacted` | Une mauvaise déclaration ou un mauvais identifiant de membre ; la même réaction donnée deux fois, refusée par le stockage |
| `Application\Reactions` | Réagir, retirer, effacer un contenu |
| `Application\ReactionBoard` | Ce que voit celui qui regarde des contenus |
| `Application\ReactionCatalog` | Les réactions du site, une fois par requête |
| `Application\ReactionsPerMember` | Combien de réactions un membre donne à un contenu |
| `Application\ReactionSubject` | Ce au sujet de quoi un *voter* est interrogé |
| `Application\DeclaredReactionSource` | Une source de la configuration |
| `Application\ConfiguredVisibility` | La visibilité de la configuration |
| `Application\DenyingReactionAccess`, `NoCurrentMember`, `NoMemberNames`, `PlainEmojiImages` | Les valeurs par défaut sûres des ports |
| `Application\Contract\ReactionInteractions`, `ContentAuthors`, `AllReactions`, `Infrastructure\UserBlocks\UserBlocksReactions` | Si un blocage entre un membre et l'auteur refuse une réaction |
| `Application\Contract\*` | `ReactionSource`, `ReactionAccess`, `CurrentMember`, `MemberNames`, `VisibilityPolicy`, `ReactionThrottle`, `EmojiImages` |
| `Application\View\*` | `ReactionPanel`, `ReactionItem`, `PickerGroup`, `ReactorsLine` |
| `Application\Event\*` | `ReactionAdded`, `ReactionRemoved` |
| `Application\Exception\*` | `ReactionRefused`, `UnknownReaction`, `TooManyReactions`, `ReactionLimitReached` |
| `Infrastructure\Doctrine\DoctrineReactionRepository`, `Infrastructure\Memory\InMemoryReactionRepository` | Les stockages : la table, ses instants en UTC ; la mémoire, vidée entre deux requêtes |
| `Infrastructure\Doctrine\BinaryKeysListener` | Les identifiants en `utf8mb4_bin` sur MySQL et MariaDB, à l'événement `loadClassMetadata` de l'ORM |
| `Infrastructure\Security\AuthorizationCheckerAccess`, `TokenCurrentMember` | Symfony Security |
| `Infrastructure\RateLimiter\SymfonyThrottle` | symfony/rate-limiter, par membre |
| `Infrastructure\Messenger\EventsOnTheBus` | Les événements sur le bus |
| `Infrastructure\Privacy\ReactionsPrivacy` | L'exportation et l'effacement |
| `Infrastructure\Media\MediaEmojiImages` | Les images comme médias, lues en une requête |
| `Infrastructure\Settings\SettingsVisibility` | La visibilité parmi les réglages |
| `Infrastructure\Http\ReactionController`, `ReactionGuard` | Le simple formulaire et ses vérifications |
| `Infrastructure\Twig\Components\ReactionsComponent` | Le Live Component `PhilReactions`, et la langue dans laquelle sa liste de noms est écrite |
| `Infrastructure\Twig\ReactionsTwig` | `reactions_preload` |
| `Infrastructure\DependencyInjection\*` | `ReactionsServices`, avec l'extension de twig/intl-extra quand TwigExtraBundle est absent ; `CsrfProtectionPass` |
| `config/routes.php` | La route du simple formulaire |
| `templates/components/Reactions.html.twig`, `templates/stopped.html.twig` | Le composant et la page d'une réaction arrêtée |
| `translations/phil_reactions.{en,fr}.php` | Les textes |
| `translations/phil_reactions+intl-icu.{en,fr}.php` | Les textes qui suivent un nombre, en ICU MessageFormat |
| `assets/src/reactions_controller.js`, `picker_controller.js`, `lib/search.js` | Les contrôleurs Stimulus et la recherche |
| `assets/styles/reactions.css` | La disposition autour des recettes |
| `assets/package.json` | Les contrôleurs pour Symfony Flex et StimulusBundle, chargés paresseusement |
