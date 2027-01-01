<!-- phil-dev source-sha256=09f94fe20a69396db9b8d4055ea0633a3e9d1003f0796f869faceca510e9f5c8 -->
# Comptes et mots de passe

## Comptes

Un compte, une ligne de `phil_identity_account`, contient son identifiant, son adresse de connexion en minuscules, la
forme canonique de cette adresse et le moment où elle a été vérifiée, le nom qu'il affiche, l'empreinte Argon2id de son
mot de passe — aucune pour un compte qui se connecte seulement avec des clés d'accès ou un fournisseur fédéré —, un
numéro de téléphone et le moment où il a été vérifié, ses rôles, les échecs de connexion de suite et le verrou auquel
ils mènent, son état et le moment où il a changé pour la dernière fois, et l'adresse avec laquelle il a demandé à se
connecter à la place, en attente jusqu'à ce que son lien soit suivi (voir [Un changement
d'adresse](#un-changement-dadresse)). Un profil plus étoffé relève de l'application.

Symfony Security le voit comme `AccountUser`, identifié par l'identifiant du compte — jamais par son adresse, qui peut
changer et ne doit pas voyager dans des liens. `AccountUserProvider` le charge par cet identifiant ou par l'adresse
saisie dans un formulaire de connexion, distingués par le `@` qu'une adresse a et qu'un identifiant n'a jamais, et
réécrit une empreinte que le hacheur de mots de passe demande de renforcer. Deux
utilisateurs sont les mêmes tant que leur identifiant, leurs rôles, leur état et l'empreinte de leur mot de passe le
sont : une session ouverte avant que le mot de passe change ou soit retiré est déconnectée à sa requête suivante. La
session où le changement est fait porte la nouvelle empreinte et reste ouverte ; les lignes des autres sessions, et les
jetons émis dans celles-ci, sont fermés aussi (voir [Appareils et sessions](sessions.md)).

`AccountUserChecker` refuse un compte qui n'est pas actif, par n'importe quelle méthode, comme un mauvais mot de passe
(`DisabledAccountException`, `Invalid credentials.`) : une connexion par mot de passe vérifie d'abord son empreinte
gardée, si bien que ni le temps ni le message ne disent que l'adresse a un compte, et le refus ne compte pas pour le
verrou. Avec `require_verified_email`, il refuse un compte dont l'adresse n'est pas vérifiée, avec
`account.unverified`, une fois la preuve passée.

### Identifiants

L'identifiant d'un nouveau compte vient du port `Application\Contract\AccountIdGenerator`, que nomme
`accounts.id_generator` :

| Valeur | Identifiant |
|---|---|
| `ulid`, par défaut | Un ULID de 26 caractères en base32 de Crockford (`UlidAccountIdGenerator`) |
| `uuid_v7` | Un UUID de version 7 en ses 36 caractères (`UuidV7AccountIdGenerator`), ordonné par le temps, comme les clés d'une application qui emploie ailleurs UUIDv7 |
| Un id de service | Un service qui implémente `AccountIdGenerator` |

Un identifiant contient de 1 à 36 lettres, chiffres et traits d'union (`Account::ID_PATTERN`) et n'est jamais donné deux
fois ; chaque table s'y réfère dans une colonne de 36 caractères. Il reste à l'intérieur du fournisseur : ce que les
clients voient comme `sub` est celui de la stratégie de sujet, `oidc.subject` (voir [Jetons](oidc-provider.md#jetons)).
Un UUIDv7 ou un ULID dit quand le compte a été créé ; avec l'un ou l'autre, donnez aux clients un sujet opaque —
`public` ou `pairwise` —, aléatoire pour eux et distinct de l'identifiant, plutôt que `account`.

### États

`Domain\Account\AccountState` nomme l'état d'un compte, assez générique pour n'importe quelle application ; seul un
compte actif se connecte :

| État | Sens |
|---|---|
| `active` | Le compte se connecte. |
| `pending` | Le compte attend une décision de l'application, comme une approbation. |
| `suspended` | Le compte est mis de côté pour un temps, par un modérateur ou après un doute, et peut revenir. |
| `closed` | Le compte est fermé, par son propriétaire ou par l'application, et attend son retrait. |

`Accounts::changeState()` fait passer un compte à un état, journalise `identity.account.state_changed` avec `from` et
`to` et, quand le compte quitte `active`, ferme chaque session du compte et les jetons émis dans celles-ci.
`Account::state()` et `stateChangedAt()` le lisent ; `isDisabled()` est vrai dans tout état sauf `active`, `disable()`
suspend un compte actif et `enable()` le rend de nouveau actif.

### Adresses

L'adresse de connexion a une forme canonique, `email_canonical`, unique parmi les comptes : deux adresses d'une même
forme canonique mènent à une même boîte de courriel, donc un seul compte suffit. L'inscription avec une autre
graphie d'une boîte connue répond comme pour l'adresse connue, et un changement d'adresse vers elle est refusé avec
`email.taken`. Le port `Application\Contract\AddressCanonicalizer` donne la forme ; l'`EmailCanonicalizer` du bundle
garde l'adresse telle que normalisée et, avec `accounts.strip_subaddress: true`, omet le sous-adressage —
`ana+news@example.com` devient `ana@example.com`. Les règles d'un fournisseur de courriel, comme les points que certains
ignorent, relèvent d'un service de l'application nommé dans `accounts.canonicalizer`. La forme d'une adresse conservée
ne change jamais d'elle-même : une nouvelle règle exige que les formes conservées soient recalculées.

Un compte peut aussi avoir une adresse pour chacun de deux autres usages, `Domain\Account\AddressPurpose` :
`recovery`, pour récupérer le compte, et `notices`, pour recevoir ses avis. Ce sont des lignes d'une seule table,
`phil_identity_address`, chacune avec sa forme canonique, qui appartient à un seul compte pour chaque usage.
`AccountAddresses` les gère :

| Méthode | Ce qu'elle fait |
|---|---|
| `set($account, $purpose, $address)` | Pose l'adresse de l'usage, non vérifiée ; refuse `sign_in` (`address.sign_in`), une adresse mal formée (`email.invalid`) ou une adresse qu'un autre compte détient pour l'usage (`email.taken`). |
| `verify($account, $purpose)` | La marque vérifiée, après un lien que l'application y a envoyé par exemple. |
| `addressFor($account, $purpose)` | Où écrire pour l'usage : son adresse vérifiée, sinon l'adresse de connexion. |
| `of($account)`, `get($account, $purpose)`, `remove($account, $purpose)` | Les lisent et les retirent. |

Les événements `identity.address.set`, `identity.address.verified` et `identity.address.removed` portent l'usage,
jamais l'adresse. Les courriels du bundle vont à l'adresse de connexion ; un `AccountMailer` de l'application peut
écrire à `addressFor()`.

## Inscription

`/register` prend l'adresse, un nom, et le mot de passe quand le module `password` est activé. Une adresse qui a déjà
un compte ne crée rien et la page répond la même chose — « vérifiez votre courriel » —, de sorte que le formulaire ne
dit à personne qui a un compte ; l'événement `identity.account.registration_for_known_email` permet à l'application
d'avertir le titulaire. Un nouveau compte reçoit un lien qui vérifie son adresse. La page répond aussi dans le même
temps : l'adresse, le mot de passe et le nom sont vérifiés avant la réponse, et le reste — la recherche de l'adresse,
le hachage, la ligne d'un nouveau compte, son courriel, et les événements d'une adresse connue et d'un nouveau compte,
`identity.account.registered` — attend que la réponse soit partie (`Accounts::registerAfterResponse()`), si bien que
ni un hachage ni une écriture ne distinguent une adresse connue d'une neuve — voir [Après la
réponse](#après-la-réponse).

### Limiter les inscriptions

Chaque inscription coûte un hachage de mot de passe, une ligne et un courriel : l'inscription est donc limitée par
défaut, par le composant Rate Limiter :

```yaml
phil_identity_provider:
    registration:
        rate_limit:
            per_ip: { limit: 10, interval: '1 hour' }
            per_address: { limit: 5, interval: '1 hour' }
            resend_delay: '5 minutes'
```

`RegistrationRateLimiter` compte les inscriptions par adresse de client — un client IPv6 par son réseau /64 — et par
adresse saisie, connue ou non, de sorte que la réponse ne dit toujours à personne qui a un compte ; un refus répond
`429` avec le formulaire et `error.registration.too_many`. Un courriel de vérification va à une adresse une fois par
`resend_delay`, qu'il soit demandé par l'inscription, par la page du compte ou par un changement d'adresse : un courriel
redemandé trop tôt n'est pas envoyé, et la page répond comme s'il l'était. Les clés sont des empreintes à clé, sous une clé dérivée de `secret` par HKDF-SHA256 pour ce limiteur seul : la
cache ne contient jamais une adresse.

Les comptes vivent dans `cache.app`, sous `lock.factory` quand il est défini. Sur plusieurs serveurs, pointez `cache.app`
vers un stockage partagé, sans quoi chaque serveur compte pour lui seul. `registration: { rate_limit: false }` désactive
les limites, pour une application qui limite elle-même la route ; `registration: false` ferme l'inscription.

## Adresses vérifiées

Chaque lien envoyé par courriel mène à `public_origin` : voir [Où mènent les liens](#où-mènent-les-liens).

Le lien de `/verify-email` porte l'identifiant du compte, une expiration et une signature calculée par le
`SignatureHasher` de Symfony Security, celui qu'utilisent ses liens de connexion, sur l'adresse et la date de sa
vérification, sous une clé dérivée de `secret` pour cet usage seulement. L'ouvrir affiche une page qui demande de
confirmer ; l'adresse est vérifiée par le formulaire que cette page envoie, avec son jeton CSRF. Les analyseurs des
services de courriel qui ouvrent les liens d'un message ne vérifient donc rien. Le lien cesse de fonctionner une fois
servi, une fois l'adresse changée, ou après `links.verify_lifetime` secondes, sans rien stocker — ou, dans le [mode
conservé](#liens-conservés), une fois son jeton servi ou révoqué.

## Un changement d'adresse

Une nouvelle adresse de connexion attend. `Accounts::changeEmail()` refuse une adresse mal formée (`email.invalid`) ou
celle d'un autre compte, sous toute graphie de la même forme canonique (`email.taken`), garde la nouvelle dans la
colonne `pending_email`, journalise `identity.account.email_change_requested` et renvoie vrai ; la page du compte envoie
alors un lien à la nouvelle adresse, `AccountMailer::sendEmailChange()`, sous le même `resend_delay` qu'un courriel de
vérification. Tant que le lien n'est pas suivi, le compte se connecte avec son ancienne adresse, qui continue de
recevoir les liens de réinitialisation, et la page montre l'adresse en attente sous celle-ci. Demander l'adresse
actuelle abandonne le changement ; en demander une autre le remplace, et le lien envoyé avant cesse de fonctionner. Un
nouveau mot de passe, changé, réinitialisé ou retiré, fait de même : il abandonne le changement en attente et met fin à
son lien, puisque qui l'a demandé est peut-être la personne que le nouveau mot de passe écarte.

L'adresse actuelle reçoit un avis dès que le changement est demandé, `AccountMailer::sendEmailChangeRequested()` : qui
tient une session ou un mot de passe volé déplacerait sinon le compte avant que la personne l'apprenne. Il ne nomme pas
la nouvelle adresse, et dit de choisir un nouveau mot de passe, qui abandonne le changement.

Le lien de `/confirm-email` est signé comme un lien de vérification, sur l'adresse, celle qui attend et la date du
dernier changement du mot de passe, et dure `links.verify_lifetime` secondes. L'ouvrir affiche une page qui demande de
confirmer ; le formulaire qu'elle envoie appelle `Accounts::confirmEmailChange()` : sous un verrou de la ligne du
compte, l'adresse en attente devient l'adresse de connexion, vérifiée, et `identity.account.email_changed` est
journalisé. Le lien est consommé dans la même transaction. Une adresse qu'un autre compte a prise entre-temps est
refusée avec `409` et `email.taken`. L'ancienne adresse reçoit ensuite un avis, `AccountMailer::sendEmailChanged()`, et,
quand le compte connecté dans ce navigateur est celui qui a changé et qu'il a une clé d'accès, la page envoie la
nouvelle adresse au gestionnaire de clés d'accès du navigateur (voir [Clés d'accès](passkeys.md)). Une faute de frappe
ne devient donc jamais l'adresse du compte, n'atteint jamais le gestionnaire de clés d'accès et n'enlève jamais les
liens de réinitialisation à la personne.

`Account::changeEmail()`, qui change l'adresse tout de suite et la laisse non vérifiée, reste pour une application qui a
prouvé la nouvelle adresse autrement.

## Effacement et export

`AccountErasure` remet et efface ce que le bundle garde d'un compte, pour une demande d'accès ou d'effacement ; quand
`phil/privacy-bundle` est installé, `IdentityPrivacy` le confie à ce bundle comme module `identity_provider`, la personne
concernée étant l'identifiant du compte.

- `export()` remet le compte — adresse, celle en attente, nom, téléphone, rôles, état et leurs dates, s'il a un mot de
  passe —, ses adresses, ses sessions, ses clés d'accès, ses seconds facteurs, ses identités liées, ses consentements et
  ses jetons encore actifs, pour chaque magasin d'un module activé. Il ne remet jamais un secret : ni empreinte de mot de
  passe, ni clé, ni secret TOTP, ni code de récupération, ni jeton.
- `erase()` ferme les sessions — les clients qui détiennent des jetons émis dans celles-ci sont avertis par la
  déconnexion par canal arrière —, révoque les familles des autres jetons, supprime les codes et les jetons, les
  consentements, les clés d'accès, les seconds facteurs, les identités liées, les adresses, les liens encore en
  circulation et les sessions, puis efface le compte : fermé, son adresse remplacée par `<identifiant>@erased.invalid`,
  que personne ne lit, n'utilise pour se connecter ni n'inscrit, et son nom, son mot de passe, son téléphone, ses rôles
  et l'adresse en attente retirés. La ligne et l'identifiant restent : le journal, les sujets `pairwise` remis aux
  clients et les autres bundles ne nomment qu'eux. Il journalise `identity.account.erased` une fois ; relancé, il ne
  trouve plus rien.

Le rapport de `phil/privacy-bundle` indique `pseudonymised` pour `phil_identity_account`, puisque l'identifiant reste et
que d'autres données peuvent y renvoyer, et `deleted` pour chaque autre table d'un magasin activé. La piste d'audit de
`phil/audit-bundle`, quand elle enregistre les événements, revient à ce bundle-là à effacer.

## Liens conservés

Par défaut, les liens sont signés et rien n'est conservé : un lien fonctionne jusqu'à son expiration ou jusqu'à ce que
les propriétés sur lesquelles il a été signé changent, et personne ne peut en révoquer un encore en circulation.
`links.mode: stored` conserve plutôt un jeton pour chaque lien :

```yaml
phil_identity_provider:
    links: { mode: stored }
```

Le lien porte alors un jeton aléatoire de 32 octets à la place de la signature ; `phil_identity_link_token` en garde
l'empreinte à clé — un HMAC sous une clé dérivée de `secret` —, le compte, l'usage, l'expiration, et la signature des
propriétés comme empreinte. Un lien est valide tant que sa ligne existe, nomme le compte et l'usage, n'a pas expiré, et
que le compte a encore les propriétés sur lesquelles il a été signé. Vérifier une adresse sert le jeton, une seule fois
même quand deux requêtes l'envoient au même moment, et vérifie l'adresse dans la même transaction de
`Application\Contract\Transactions` : quand l'écriture échoue, le lien fonctionne de nouveau. Une réinitialisation de mot
de passe révoque chaque lien de réinitialisation du compte, et un nouveau mot de passe chaque lien qui confirme un
changement d'adresse. Une copie de la table n'ouvre aucun compte.

`AccountLinks::revoke($account, $purpose)` révoque les liens d'un compte encore en circulation — d'un usage, ou de tous
—, et journalise `identity.links.revoked` avec leur nombre, comme après un doute sur la boîte de courriel.
`phil:identity-provider:purge` retire les jetons expirés. Les liens de connexion du module `login_link` sont les liens
de connexion de Symfony Security : donnez au `login_link` du pare-feu son `max_uses` et un `used_link_cache` partagé
pour qu'ils ne fonctionnent qu'une fois.

## Mots de passe

Un nouveau mot de passe doit compter de 8 à 4096 caractères — la borne empêche un calcul d'empreinte de devenir un déni
de service —, atteindre `password.min_score` sur l'estimateur de force de `phil/passwords`, l'adresse et le nom du
compte comptant parmi les premières hypothèses de l'attaquant, et, avec `password.breach_check`, être absent de Pwned
Passwords, interrogé par k-anonymat. Une source de fuites qui ne répond pas ne fait pas refuser le mot de passe. Les
raisons reviennent sous forme de clés de traduction : `password.too_short`, `password.too_long`, `password.too_weak`,
`password.breached`.

Pour montrer la force pendant la saisie, installez la recette `password-strength` du kit commun du Symfony UX Toolkit
(`php bin/console ux:install password-strength --kit=common`) et allumez `password.strength_meter` : les pages
d'inscription, de réinitialisation et du compte placent le champ dans la recette, comme [`phil/passwords` le
montre](../../../passwords/doc/fr/strength.md#dans-le-navigateur), le `low` de la jauge réglé sur
`password.min_score`, aucun `minScore`, et les libellés `password.strength.0` à `password.strength.4`. L'option est
éteinte par défaut. La recette suit l'entropie de symfony/validator, pas l'estimateur que le bundle vérifie : sa note
n'est qu'une indication, et le serveur reste juge.

Les mots de passe sont hachés par le hacheur de mots de passe de Symfony Security : le bundle préconfigure `sodium` —
Argon2id — pour `AccountUser`, et l'application peut l'ajuster dans `security.password_hashers`.

### Le plafond des vérifications de mot de passe

Chaque empreinte Argon2id prend des dizaines de mébioctets. Une rafale de connexions échouées réparties sur beaucoup de
comptes et beaucoup d'adresses passe sous les limiteurs par adresse et par compte, mais un serveur qui calculerait
chaque empreinte en même temps manquerait de mémoire. Le bundle décore la fabrique de hacheurs de mots de passe de
Symfony Security : chaque empreinte et chaque vérification du mot de passe d'un compte — connexion, changement,
réinitialisation, inscription — prend d'abord l'une des `password.semaphore.slots` places d'un sémaphore du composant
Semaphore, chaque place étant un verrou du composant Lock, et attend jusqu'à `password.semaphore.wait` secondes qu'une
se libère. Passé cette attente, la connexion est refusée avec
`password.busy`, qui ne compte jamais vers le verrou du compte. Savoir si une empreinte doit être recalculée ne prend
aucune place. Les hacheurs des autres classes d'utilisateurs sont laissés tels quels.

Le plafond appartient à chaque serveur, puisque la mémoire aussi : la valeur par défaut garde des fichiers flock dans le
répertoire temporaire, et un verrou meurt avec le processus qui le tenait. `password.semaphore.lock_factory` nomme une
autre `LockFactory`, par exemple une sur `SemaphoreStore` ; un magasin partagé par tous les serveurs plafonnerait tout le
site au nombre de places.

```yaml
phil_identity_provider:
    password:
        semaphore: { slots: 8, wait: 2.0 }
```

## Le mot de passe oublié

`/forgot-password` envoie un lien à l'adresse quand elle a un compte, et répond la même chose, dans le même temps, quand
elle n'en a pas : l'adresse est cherchée, et le lien signé et envoyé, une fois la réponse partie. Le lien de `/reset-password` est signé sur l'adresse à laquelle il a été envoyé, l'empreinte du mot de passe et la date
de son dernier changement : il cesse de fonctionner dès que le mot de passe ou l'adresse change — un lien encore en
circulation à une ancienne adresse ne réinitialise rien —, ou après `links.reset_lifetime` secondes. Le suivre et choisir un mot de
passe vérifie aussi l'adresse, ce que le lien a prouvé, ferme toutes les sessions du compte et révoque tous les codes
et jetons qu'il a accordés, ceux liés à aucune session compris.

Quand l'adresse n'était pas encore vérifiée, quelqu'un d'autre a pu l'inscrire et préparer son retour. La
réinitialisation retire alors aussi, dans la même transaction, les clés d'accès, l'application d'authentification, les
codes de récupération, les identités liées, le numéro de téléphone, les autres adresses et les consentements du compte ;
la page le dit, et `identity.account.unproven_methods_removed` est journalisé avec le nombre de chacun. Un compte dont
l'adresse était déjà vérifiée les garde tous, et la page liste ce qui l'ouvre encore — clés d'accès,
application, codes de récupération, identités liées, téléphone, autres adresses, applications autorisées —, à passer en
revue après un doute.

Le lien sert une fois même quand deux requêtes le présentent en même temps : `Accounts::resetPassword()` pose le mot de
passe par `AccountRepository::apply()`, qui relit le compte sous un verrou de sa ligne, et seulement s'il a encore
l'adresse, l'empreinte et la date sur lesquelles le lien a été signé. La requête qui arrive en second voit le lien comme déjà
servi.

Un mot de passe changé depuis la page du compte ferme les autres sessions du compte et garde celle où il a été changé.

## Le verrou

`PasswordSignInListener` surveille les connexions par mot de passe de chaque authentificateur du pare-feu —
`form_login`, `json_login`, `http_basic`. Une adresse inconnue fait hacher le mot de passe par le hacheur
d'`AccountUser` avant d'être refusée, de sorte qu'elle prend autant de temps qu'un mauvais mot de passe ; une
inscription avec une adresse connue hache aussi son mot de passe. Avant que le mot de passe soit vérifié, un compte
verrouillé est refusé, de sorte que les tentatives de devinette se poursuivent contre rien : son empreinte gardée est
vérifiée quand même et la réponse jetée, et le refus est celui d'un mauvais mot de passe, `Invalid credentials.`, de
sorte que ni le temps ni le message ne disent à qui devine que le verrou est posé. Ce refus, une
`LockedAccountException`, ne compte pas vers le verrou ; un mauvais mot de passe, oui ; une réussite remet le compte à
zéro. Après `lockout.threshold` échecs de
suite, chaque échec de plus verrouille le compte deux fois plus longtemps que le précédent, de `lockout.base` secondes
jusqu'à `lockout.max`. Le verrou refuse seulement le mot de passe : une clé d'accès, qu'un attaquant qui devine ne peut
pas rejouer, connecte quand même. Chaque échec est compté sur le compte relu sous un verrou de sa ligne, de sorte que
des échecs au même moment comptent tous.

Le verrou laisse quiconque connaît une adresse en verrouiller le propriétaire en échouant exprès. `lockout: false` le
désactive : les échecs sont toujours comptés et journalisés comme `identity.sign_in.failed`, et rien n'est verrouillé.
Les essais sont alors laissés au [limiteur de connexion](#limiter-les-connexions), qui compte par adresse, par
identifiant et adresse, et par identifiant quelle que soit l'adresse, et qui refuse les tentatives plutôt que le
compte : activez `login_limiter` avec lui.

```yaml
phil_identity_provider:
    lockout: false
    login_limiter: { enabled: true }
```

## Après la réponse

Les courriels du bundle — vérification, changement d'adresse, réinitialisation, lien de connexion, connexion risquée —
sont rendus et remis au transport au `kernel.terminate`, une fois que PHP-FPM a envoyé la réponse, de sorte qu'une page
qui en envoie un répond aussi vite qu'une page qui n'en envoie aucun. `AfterResponseAccountMailer` décore
`AccountMailer`, celui du bundle ou celui de l'application, et garde chaque message dans
`Application\Contract\AfterResponse` ; `TerminateAfterResponse` les exécute au `kernel.terminate`, au
`console.terminate` pour une commande, et à la remise à zéro des services entre deux requêtes d'un worker. Une
réinitialisation ou un lien de connexion demandés pour une adresse — leur recherche, leur signature et leur événement —
et toute une inscription sauf ses vérifications attendent de la même façon. Tout
s'exécute dans le même processus, dans la langue de la requête : rien n'attend dans une file. Une erreur du transport
ne paraît plus sur la page, qui a déjà dit « vérifiez votre courriel » : elle est levée après le départ des autres
messages, pour que le gestionnaire d'erreurs de l'application la journalise.

## Limiter les connexions

Le `login_throttling` du pare-feu limite les tentatives devant chaque authentificateur. Son limiteur par défaut compte
par adresse et par identifiant et adresse ; une attaque répartie sur beaucoup d'adresses reste sous les deux. Avec
`login_limiter` activé, le bundle offre un limiteur qui compte aussi par identifiant, quelle que soit l'adresse :

```yaml
# config/packages/phil_identity_provider.yaml
phil_identity_provider:
    login_limiter:
        enabled: true
        account_max_attempts: 50   # per identifier, whatever the address
        cache_pool: cache.redis    # shared by every server

# config/packages/security.yaml
security:
    firewalls:
        main:
            login_throttling:
                limiter: phil_identity_provider.login_limiter
```

`LoginRateLimiter` compte trois choses à chaque `login_limiter.interval` : les tentatives par adresse — un client IPv6
par son réseau /64 —, `network_max_attempts` ; par identifiant et adresse, `max_attempts` ; par identifiant, quelle que
soit l'adresse, `account_max_attempts`. Les clés sont des empreintes à clé de l'adresse et de l'identifiant en
minuscules, sous une clé dérivée de `secret` par HKDF-SHA256 pour ce limiteur seul : le cache ne garde ni l'une ni l'autre. Une connexion réussie efface les deux comptes de son identifiant et
rend son jeton à son adresse. Les options de `login_throttling` lui-même, `max_attempts` et `interval`, ne sont plus
lues dès qu'un limiteur est nommé.

Deux réglages comptent :

- Le compte par identifiant peut être dépensé par quiconque connaît une adresse : échouer exprès retient les connexions
  de ce compte pendant l'intervalle. Gardez `account_max_attempts` bien au-dessus de `max_attempts` ; les clés d'accès
  et les liens de connexion passent par le même pare-feu, et l'application qui veut les épargner nomme leurs
  authentificateurs dans un autre pare-feu ou un autre limiteur. Le verrou progressif, qui refuse seulement le mot de
  passe, reste par-dessus.
- L'adresse est celle que voit Symfony. Derrière un mandataire ou un répartiteur de charge, réglez
  `framework.trusted_proxies` et `framework.trusted_headers` sur les seuls mandataires : sinon tous les clients
  partagent l'adresse du mandataire et sa limite, ou, avec un en-tête cru de n'importe qui, un client choisit son
  adresse et y échappe.

Les comptes vivent dans `login_limiter.cache_pool`, `cache.rate_limiter` par défaut : sur plusieurs serveurs, une
réserve sur un stockage partagé — Redis, une base de données — compte pour tous, et `login_limiter.lock_factory`, sur
un stockage de verrous partagé, fait compter deux tentatives au même moment. Le bundle confie la réserve au
`RateLimitGuard` de `phil/rate-limit` : dans l'environnement `prod`, une réserve locale à chaque serveur — le système de
fichiers, APCu, un tableau — fait échouer la construction du conteneur, sauf si `login_limiter.single_server: true` dit
que l'application tourne sur un seul serveur.

## Signaler les abus

Avec phil/rate-limit-bundle installé et son canal d'abus actif, `Infrastructure\Abuse\AbuseReports` y signale ce
qu'une attaque contre les comptes laisse derrière elle : une connexion ratée à un compte connu
(`identity_provider.sign_in_failed`, avec le nombre de `failures`), un compte verrouillé
(`identity_provider.account_locked`), un jeton de rafraîchissement utilisé deux fois (`identity_provider.token_reuse`),
une connexion refusée par le `login_throttling` d'un pare-feu (`identity_provider.login_throttled`, avec le `firewall`)
et une inscription refusée par ses limites (`identity_provider.registration_limited`). Aucun compte, aucune adresse ni
aucun identifiant n'est signalé : le canal nomme le client par son réseau anonymisé et journalise une ligne par type,
client et route à chaque fenêtre
([phil/rate-limit-bundle](https://github.com/parler-haut-interagir-librement/rate-limit-bundle/blob/main/doc/fr/abuse.md)).
Une connexion à une adresse inconnue n'inscrit aucun événement ; la limitation du pare-feu signale un client qui
insiste.

## Où mènent les liens

Les liens des courriels — vérification, réinitialisation, connexion — sont des adresses absolues, et une requête nomme
son propre hôte dans son en-tête `Host`. Sans précaution, quelqu'un demande un lien de réinitialisation pour une autre
personne en nommant son propre hôte : la personne reçoit un vrai lien signé qui mène à cet hôte, et un clic livre le
jeton. La signature couvre le compte et l'expiration, non la destination du lien.

Le bundle construit donc ces liens sur `public_origin`, l'adresse canonique du site :

```yaml
phil_identity_provider:
    public_origin: '%env(APP_PUBLIC_ORIGIN)%'   # https://example.com
```

Le contexte du routeur nomme cette origine — schéma, hôte et port — pendant la génération du lien, et le contexte de la
requête revient aussitôt ; le chemin de base de l'application est conservé. `phil/url` lit l'origine au démarrage du
noyau : une adresse `http` ou `https` avec un nom d'hôte, sans adresse IP, sans chemin, sans requête ni fragment ;
`localhost` seulement en mode débogage. Une application qui sert un hôte par locataire remplace
`Application\Contract\LinkOrigin` par la sienne, qui connaît l'hôte du locataire.

Sans `public_origin`, les liens prennent l'hôte de la requête, que `framework.trusted_hosts` doit borner :

```yaml
framework:
    trusted_hosts: ['^example\.com$']
```

Une requête vers un autre hôte est alors refusée avec `400` avant qu'aucun lien soit fait. Dans l'environnement `prod`,
le bundle refuse de démarrer quand ni `public_origin` ni `framework.trusted_hosts` n'est réglé. Régler les deux est le
plus sûr : les hôtes de confiance refusent les requêtes falsifiées vers chaque page, l'origine fixe la destination des
courriels.

## La page du compte

`/account` montre le nom, l'adresse et si elle est vérifiée, l'adresse qui attend son lien s'il y en a une, les
formulaires qui les changent ainsi que le mot de passe, et des liens vers les pages des modules activés. Changer l'adresse ou le mot de passe exige une preuve récente de
la méthode la plus forte du compte : voir [Réauthentification](step-up.md).

Un nom qui en devient un autre journalise `identity.account.renamed` et distribue son `IdentityEvent`, qui ne porte
jamais le nom. Une application qui en garde une copie, dans un index de recherche ou dans un autre site, lit le nouveau
dans le compte :

```php
#[AsEventListener]
public function onIdentityEvent(IdentityEvent $event): void
{
    if (IdentityEventType::AccountRenamed === $event->type && null !== $event->accountId) {
        $this->members->rename($event->accountId, $this->accounts->get($event->accountId)?->displayName());
    }
}
```
