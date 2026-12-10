<!-- phil-dev source-sha256=28d31f0fde0e09dd77d79fd85f8a97b28fb2406267dcdafb137151e309b99035 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\EasyReadBundle\PhilEasyReadBundle` | Le bundle : sa configuration `phil_easy_read` et ses services. |
| `Application\Exception\EasyReadBundleExceptionInterface` | Chaque exception que le bundle lève de lui-même. |
| `Application\Exception\ValidationConflict` | Une relecture concurrente a validé d'abord une autre version du même contenu, au même niveau et dans la même langue. |
| `Application\Exception\StoredVersionUnreadable` | Une ligne des tables garde une valeur que le bundle n'écrit jamais. |
| `Infrastructure\Doctrine\DbalEasyReadStore` | Le magasin de `phil/easy-read` sur Doctrine DBAL. |
| `Infrastructure\Doctrine\EasyReadTables` | Les deux tables sous leur préfixe ; `versions()`, `reviews()`, `slot()`, `configure()`, `write()`, `read()`. |
| `Infrastructure\Doctrine\EasyReadSchemaListener` | Ajoute les tables au schéma que génère l'ORM. |
| `Infrastructure\Form\DraftType` | Le formulaire d'une nouvelle version : niveau, langue, public, obstacles et texte. |
| `Infrastructure\Form\ReviseType` | Le formulaire d'un nouveau texte. |
| `Infrastructure\Form\JustificationsType` | Le formulaire d'une soumission : une raison par règle qui trouve encore quelque chose. |
| `Infrastructure\Form\ReviewType` | Le formulaire d'une relecture : approuvée ou non, et un commentaire. |
| `Infrastructure\Form\LinesTransformer` | Une liste de lignes vers et depuis le texte d'une zone de texte. |
| `Infrastructure\Form\FormErrors` | Les erreurs des formulaires, traduites dans le domaine `phil_easy_read`. |
| `Infrastructure\Privacy\EasyReadPrivacy` | L'export et l'effacement de `phil/privacy-bundle`. |
| `Infrastructure\Twig\EasyReadExtension` | Les fonctions Twig `phil_easy_read_current()` et `phil_easy_read_logo()`. |

## Services

| Service | Rôle |
|---|---|
| `Phil\EasyRead\EasyRead` | Le service de la bibliothèque, public, sur le magasin, le vérificateur, l'horloge et les approbations de lecteurs configurés. |
| `Phil\EasyRead\Checker` | Le vérificateur, public, avec les règles de la configuration. |
| `Phil\EasyRead\Contract\EasyReadStoreInterface` | Un alias, public, du magasin Doctrine, ou du magasin en mémoire. |
| `phil_easy_read.clock` | L'horloge du service, `Symfony\Component\Clock\Clock`. |

## Gabarits et traductions

| Nom | Rôle |
|---|---|
| `@PhilEasyRead/version.html.twig` | Une version validée à côté de sa source ; variables `version` et `heading`. |
| `phil_easy_read` | Le domaine de traduction des formulaires et du gabarit, en anglais et en français. |
