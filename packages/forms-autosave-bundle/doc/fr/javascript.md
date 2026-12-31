<!-- phil-dev source-sha256=8ffccdd32a6995e2ece0241488f57e41537e59e76722788e27eee60e4ee226f2 -->
# JavaScript

## Le contrôleur

`assets/src/autosave_controller.js`, enregistré sous le nom `phil--forms-autosave-bundle--autosave`, s'exécute sur la
balise du formulaire, où l'option `autosave` le place.

| Valeur | Valeur par défaut | |
|---|---|---|
| `key` | | La clé du brouillon |
| `previousKeys` | `[]` | Les clés que le formulaire avait sous les [secrets remplacés](configuration.md#changer-le-secret), la plus récente en premier |
| `version` | | La version de la structure du formulaire |
| `ttl` | `604800` | Les secondes pendant lesquelles un brouillon est conservé |
| `debounce` | `800` | Les millisecondes après la dernière modification avant un enregistrement ; jamais moins de 100 |
| `serverDebounce` | `5000` | Les millisecondes après le dernier enregistrement avant l'envoi du brouillon au serveur ; jamais moins de 1 000 |
| `maxBytes` | `262144` | La taille maximale d'un brouillon conservé |
| `endpoint` | | L'URL du brouillon sur le serveur ; sans elle, les brouillons restent dans le navigateur |
| `previousEndpoints` | `[]` | Les URL des brouillons du serveur sous ces clés |
| `csrf` | | Le nom du témoin CSRF du point de terminaison |
| `invalid` | `false` | Le formulaire revient d'une soumission invalide |
| `labels` | Anglais | Les textes de la région active, de l'avis et de ses boutons |

À sa connexion, le contrôleur oublie les brouillons dont le serveur a dit qu'ils avaient été envoyés et lit le brouillon
de sa clé. Sauf si le formulaire revient invalide, il le remet en place et affiche l'avis. Avec un point de terminaison,
il lit ensuite le brouillon du serveur : il le remet en place quand le navigateur n'en avait aucun et que rien n'a été
tapé entre-temps, et sinon le signale comme plus récent quand c'est une autre révision que celle lue par ce navigateur,
qu'il contient d'autres valeurs et qu'il n'est pas un enregistrement de cette page dont la réponse s'est perdue. Chaque `input` ou `change` enregistre une fois la frappe arrêtée ; `submit` et
`pagehide` enregistrent tout de suite. `submit` annule aussi l'enregistrement qui attendait de partir vers le serveur,
que la modification suivante programme de nouveau, et dit au serveur la [révision envoyée](forms.md#soumissions).

Un seul enregistrement à la fois est en route vers le serveur. Celui que le serveur n'a pas gardé est annoncé dans
l'avis, et renvoyé quand le navigateur annonce le retour du réseau, à la modification suivante ou par le bouton `retry`.

Ses actions sont celles des boutons de l'avis :

| Action | |
|---|---|
| `discard` | Remet les valeurs avec lesquelles la page a été affichée et retire le brouillon, ici et sur le serveur ; si l'un des deux échoue, l'avis reste pour essayer de nouveau |
| `dismiss` | Masque l'avis ; après un conflit, les valeurs du formulaire remplacent le brouillon plus récent au prochain enregistrement |
| `useServer` | Met dans le formulaire le brouillon plus récent du serveur |
| `retry` | Envoie tout de suite au serveur le brouillon qu'il n'a pas gardé |

Il émet `phil--forms-autosave-bundle--autosave:restored`, avec les champs remis en place dans `detail.fields`
— seulement ceux que le formulaire conserve encore, avec leurs valeurs actuelles —, et
`phil--forms-autosave-bundle--autosave:discarded`, une fois le brouillon supprimé. Chaque champ qu'il modifie reçoit un
événement `change` qui se propage.

## L'état

La région active est la cible `status`, `role="status"` et `aria-live="polite"` : elle annonce chaque enregistrement,
une restauration, un abandon réussi ou raté, un conflit, un enregistrement que le serveur n'a pas gardé, un brouillon
trop gros ou un navigateur qui refuse le stockage. L'avis est la cible `notice`, avec son `message` et les boutons
`useServer`, `retry`, `discard` et `dismiss`, chacun affiché seulement quand il s'applique. Le gabarit du bundle et
l'`AutosaveStatus` des trousses les dessinent ; sans eux, le contrôleur ajoute les siens en haut du formulaire. Il
ajoute le bouton `retry` à un avis qui n'en a pas.

| Le serveur | L'avis dit |
|---|---|
| Est injoignable, ou échoue | `failed` : le texte reste dans ce navigateur. Quand ce navigateur ne l'a pas gardé non plus, `failedUnkept` à la place : le copier avant de quitter la page |
| Répond `403` | `refused` : la session de la personne a peut-être pris fin |
| A gardé un autre brouillon entre-temps | `conflict`, avec le bouton `useServer` |
| A gardé un brouillon d'une autre version du formulaire | `otherVersion` : il ne peut pas être affiché ici, et le texte peut seulement le remplacer |

Un échec donne aussi `lastSaved`, l'heure du dernier brouillon que le serveur a gardé depuis l'ouverture de la page,
`{time}`, dans la langue de la page, avec la date quand c'était un autre jour.

Un formulaire qui grossit au-delà de `maxBytes` garde le dernier brouillon conservé en deçà, jusqu'à son échéance ou à
l'envoi du formulaire : l'état dit `tooLargeKept`, que le brouillon d'avant les derniers changements est toujours là, ou
`tooLarge` quand il n'y en a aucun qui puisse être remis en place. Quand le navigateur a gardé le brouillon et que le
serveur en refuse la taille, l'état dit `tooLargeServer` : il est sur cet appareil seulement.

## Les modules

| Module | |
|---|---|
| `lib/fields.js` | Les champs conservés, leurs valeurs lues et réécrites, la comparaison de deux ensembles, les éditeurs remontés |
| `lib/storage.js` | Les brouillons dans le stockage local sous `phil-autosave:<key>`, chaque accès protégé ; les témoins des formulaires envoyés |
| `lib/debounce.js` | Une étape exécutée une fois les modifications arrêtées, forcée ou annulée |
| `lib/csrf.js` | Un nouveau jeton pour chaque requête qui modifie un brouillon, dans un en-tête et un témoin |
| `lib/server.js` | `DraftClient` : lire, enregistrer par révision, abandonner ; une requête échouée reçoit une réponse, jamais une exception |
| `lib/ui.js` | Les libellés anglais, la fusion des libellés de la page, l'état et l'avis construits quand le gabarit n'en a pas |

## Stockage local

Un brouillon est stocké sous la forme `{"v": 1, "version", "savedAt", "expiresAt", "revision", "fields"}`.
`expiresAt` est écrit à chaque enregistrement, d'après le `ttl` de ce moment : augmenter `ttl` plus tard ne ramène pas
un brouillon expiré, et le réduire s'applique aussitôt. Un brouillon gardé par une version antérieure reçoit son échéance
à la prochaine ouverture de son formulaire. Une fenêtre privée, un stockage bloqué ou un quota plein laisse le
formulaire fonctionner sans brouillon, et l'état le dit. Un brouillon d'une autre version, expiré, daté de plus d'une minute dans le futur, ou qui n'est pas un brouillon du tout est
retiré à la lecture.
