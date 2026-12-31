<!-- phil-dev source-sha256=b5cfdbdda85595dbc275cc13b44df6320e39a255e9fc0aca92ce2aff94a58048 -->
# Pages et messages

Les routes viennent de `config/routes.php`, sous le préfixe que leur donne l'application. Chaque page étend la mise en
page de `phil_guardian_consent.layout` et lit son texte dans le domaine de traduction `phil_guardian_consent`, en
anglais et en français.

| Route | Chemin | Qui | Rôle |
|---|---|---|---|
| `phil_guardian_consent_request` | `GET /request` | Le membre connecté | Montre les fonctionnalités, chacune refusée jusqu'à la réponse du parent, et le formulaire qui demande l'adresse du parent. |
| `phil_guardian_consent_request_send` | `POST /request` | Le membre connecté | Envoie la demande ; redirige vers `/request?sent=1` avec un `303`. |
| `phil_guardian_consent_open` | `GET /confirm/{token}` | Le parent, sans compte | Montre le nom du membre, le texte de `notice.url` et une case par fonctionnalité demandée. |
| `phil_guardian_consent_decide` | `POST /confirm/{token}` | Le parent, sans compte | Enregistre la réponse, une preuve datée par fonctionnalité, et consomme le lien. |
| `phil_guardian_consent_handover` | `GET /handover` | Le membre connecté | Une fois l'âge du consentement atteint, montre ses choix, ceux que le parent a donnés gardés tels quels. |
| `phil_guardian_consent_handover_save` | `POST /handover` | Le membre connecté | Enregistre les choix du membre lui-même ; redirige vers `/handover?saved=1` avec un `303`. |

## Ce que répond une page

| Cas | Statut | Ce que dit la page |
|---|---|---|
| Un formulaire dont le jeton CSRF n'est pas celui de la session | `422` | La page revient, rien n'est enregistré. |
| Un membre qui n'est pas un mineur sous l'âge du consentement | `409` | Aucun consentement d'un parent n'est requis. |
| Une adresse ou une fonctionnalité que la bibliothèque refuse | `422` | La page revient avec ce qui a été saisi. |
| Des choix envoyés sur une ancienne version du texte | `422` | La page revient : le texte a changé, à lire avant d'enregistrer de nouveau. |
| Une passation demandée avant l'âge du consentement | `409` | Pas encore. |
| Un lien inconnu, déjà utilisé, ou d'une ancienne clé | `404` | Le lien ne s'ouvre plus. |
| Un lien au-delà de sa durée de vie | `410` | Le lien a expiré : le membre demande à nouveau. |
| Un lien vers un membre qui n'a plus besoin de consentement | `409` | Rien à répondre. |
| Une réponse que la bibliothèque refuse | `422` | La page revient. |

Les pages du parent sont scellées : `Cache-Control: no-store, private`, `Referrer-Policy: no-referrer` et
`X-Robots-Tag: noindex, nofollow`, pour que le lien qui porte le jeton reste hors des caches, de l'adresse que le
navigateur transmet à un autre site et des moteurs de recherche. Le formulaire du parent n'a pas besoin de jeton CSRF :
le jeton du lien, un secret que seul le parent a reçu, le protège.

## Les courriels

| Gabarit | Envoyé quand | À |
|---|---|---|
| `@PhilGuardianConsent/email/confirmation.html.twig` | Le membre demande | L'adresse du parent, avec le lien vers `/confirm/{token}` |
| `@PhilGuardianConsent/email/handover.html.twig` | Le balayage trouve un membre qui a atteint l'âge du consentement | L'adresse du membre, donnée par le `MemberDirectory` ; sans adresse, redemandée à chaque balayage |

Chaque gabarit définit trois blocs, `subject`, `text` et `html`. Les courriels passent tout de suite par les transports
de Mailer, jamais par Messenger : une file garderait le jeton du lien là où quiconque la lit pourrait répondre.

Dans votre propre gabarit, entourez le contenu des blocs `subject` et `text` de `{% autoescape false %}` ; jamais le bloc
`html`. Écrivez l'expiration avec `date('Y-m-d H:i T')` : `T` distingue l'heure d'été de l'heure normale, la nuit du
recul de l'heure.

## La version du texte

Une page nomme la version du texte sur lequel porte le consentement. Elle y mène par `notice.url` quand c'est la version
courante, ou quand l'adresse contient `{version}` ; sinon, une ancienne version est nommée sans lien, avec une phrase
qui dit que le texte a changé. Votre propre `handover.html.twig` envoie la version qu'il a montrée, `<input
type="hidden" name="notice" value="{{ notice }}">`, pour que des choix faits sur un ancien texte soient redemandés.

## Les gabarits

Remplacez un gabarit à la manière de Symfony, sous `templates/bundles/PhilGuardianConsentBundle/` :

| Gabarit | Page |
|---|---|
| `layout.html.twig` | La page que toutes les pages étendent, sans script ni feuille de style d'un tiers |
| `request.html.twig` | La demande du membre |
| `handover.html.twig` | Les choix du membre lui-même |
| `confirm.html.twig` | La réponse du parent |
| `answered.html.twig` | La réponse enregistrée |
| `unavailable.html.twig` | Un lien qui ne s'ouvre plus, expiré, ou sans rien à répondre |
| `_messages.html.twig`, `_notice.html.twig` | Les refus, et le lien vers le texte |
