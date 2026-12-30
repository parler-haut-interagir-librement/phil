<!-- phil-dev source-sha256=5173faf58608105ce29f7d02dc5774609d30cf50dd2d3e9c66b10dc28d4db4c7 -->
# Référence

## PHP

| Classe | Rôle |
|---|---|
| `PhilFormsAutosaveBundle` | La configuration, le mappage, le jeton CSRF et les ressources ajoutés en préfixe, la passe de compilation |
| `Domain\ValueObject\DraftKey` | Le nom opaque d'un brouillon |
| `Domain\ValueObject\DraftContent` | Une version de structure et les valeurs des champs, bornées, vers JSON et depuis JSON |
| `Domain\Model\Draft` | Un brouillon du serveur : empreinte du propriétaire, clé, révision, contenu scellé, dates d'enregistrement et d'expiration |
| `Domain\Exception\AutosaveException`, `InvalidDraft` | Le marqueur des exceptions du bundle ; ce dont on ne peut pas faire un brouillon |
| `Application\DraftKeys` | Les clés et les empreintes des propriétaires, dérivées avec le secret et ceux qu'il a remplacés |
| `Application\Drafts` | Lire, enregistrer par révision, abandonner, purger ; donner ou supprimer tous les brouillons d'un utilisateur |
| `Application\DraftCopy` | Un brouillon lu et ouvert |
| `Application\PlainSealer` | Des contenus stockés en clair |
| `Application\Contract\DraftStore`, `DraftOwner`, `DraftSealer` | Les ports |
| `Application\Exception\RevisionConflict`, `DraftTooLarge` | Un enregistrement d'une autre révision ; un brouillon trop gros |
| `Infrastructure\Form\AutosaveTypeExtension` | L'option `autosave` |
| `Infrastructure\Form\FormStructure` | La version de la structure d'un formulaire |
| `Infrastructure\Form\AutosaveLabels` | Les libellés du contrôleur, traduits |
| `Infrastructure\Http\DraftController`, `DraftRequest`, `Routes` | Les points de terminaison, la vérification de leurs requêtes, les noms des routes |
| `Infrastructure\Http\SubmittedDraft`, `DoneCookie` | Les formulaires soumis gardés jusqu'à la réponse ; leurs brouillons oubliés |
| `Infrastructure\Doctrine\DoctrineDraftStore` | Le stockage dans `phil_form_draft` |
| `Infrastructure\Doctrine\BinaryKeysListener` | `owner` et `draft_key` en `utf8mb4_bin` sur MySQL et MariaDB, au `loadClassMetadata` de l'ORM ([server-store.md](server-store.md#collation-de-la-clé)) |
| `Infrastructure\Memory\InMemoryDraftStore` | Le stockage en mémoire, pour les tests |
| `Infrastructure\KeyManagement\KeyManagementSealer` | Des contenus scellés par le composant KeyManagement de Symfony |
| `Infrastructure\Security\TokenDraftOwner` | L'utilisateur de Symfony Security |
| `Infrastructure\Privacy\DataSubjectDraftOwner` | La personne aux demandes de laquelle `phil/privacy-bundle` répond |
| `Infrastructure\Privacy\DraftsPrivacy` | Les brouillons dans l'exportation et l'effacement de `phil/privacy-bundle` |
| `Infrastructure\Console\PurgeCommand` | `phil:forms-autosave:purge` |
| `Infrastructure\DependencyInjection\AutosaveServices`, `ServerStorePass` | Les services et leur complément |

## Fichiers

| Fichier | Rôle |
|---|---|
| `config/routes.php` | Les routes des points de terminaison |
| `templates/status.html.twig` | La région active et l'avis |
| `translations/phil_forms_autosave.{en,fr}.php` | Les libellés |
| `assets/package.json` | Le contrôleur, pour le StimulusBundle |
| `assets/src/autosave_controller.js` | Le contrôleur |
| `assets/src/lib/*.js` | Ses modules ; voir [JavaScript](javascript.md) |
| `assets/styles/forms-autosave.css` | L'apparence de l'état et de l'avis |
| `tests/Fuzz/draft.php` | La cible de fuzzing du lecteur des brouillons stockés |
