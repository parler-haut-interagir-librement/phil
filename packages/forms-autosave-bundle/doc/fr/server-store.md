<!-- phil-dev source-sha256=be9b99b7d2db3f6262ce1288051a0629258c2ab3d208fb26fe65f67cb65f1038 -->
# Le stockage serveur

Avec `server.enabled`, les brouillons d'un utilisateur connecté sont aussi conservés sur le serveur, pour qu'ils le
suivent sur un autre appareil. Les brouillons d'un visiteur restent dans son navigateur.

## Utilisateurs

`DraftOwner` nomme l'utilisateur : par défaut `DataSubjectDraftOwner`, la personne aux demandes de laquelle
`phil/privacy-bundle` répond, quand ce bundle est installé ; sinon `TokenDraftOwner`, l'identifiant d'utilisateur de
Symfony Security. La
table n'en garde qu'une empreinte à clé, de 64 chiffres hexadécimaux, sous une clé dérivée du secret par HKDF-SHA256 sous
`phil_forms_autosave.draft_key`, et chaque lecture ou écriture se fait sous
l'empreinte de l'utilisateur courant : un utilisateur n'atteint donc jamais le brouillon d'un autre, même avec sa clé.

Un brouillon gardé sous un secret de [`previous_secrets`](configuration.md#changer-le-secret) est trouvé aussi, et son
prochain enregistrement le garde sous le secret actuel.

## Demandes d'accès et d'effacement

Avec `phil/privacy-bundle` 0.6.4 ou plus récent installé, les brouillons d'une personne sont dans la réponse à ses
demandes, sous le module `forms_autosave`. L'exportation donne `drafts`, chacun avec `saved_at`, `delete_after` et
`fields` ; celui qui ne s'ouvre plus a `unreadable` au lieu de ses champs, et l'exportation ne le supprime pas.
L'effacement les supprime tous. Les brouillons dans les navigateurs de la personne sont hors de portée du serveur.

L'identifiant de la demande doit être celui que donne `DraftOwner`. C'est le cas par défaut, la classe de l'utilisateur
implémentant `DataSubjectUser` ; un `server.owner` de votre cru donne le même identifiant que votre
`CurrentDataSubject`.

## Révisions et conflits

Chaque enregistrement nomme la révision qu'il remplace, null pour un premier enregistrement. La première révision d'un
brouillon est un nombre aléatoire : un onglet encore ouvert sur un brouillon abandonné, envoyé ou expiré depuis ne tient
donc pas la révision du suivant. Le serveur conserve le
brouillon par comparaison et échange : une insertion échoue si le brouillon existe, un remplacement si une autre
révision a été enregistrée entre-temps. Dans les deux cas, le point de terminaison répond `409` avec la révision
conservée, et le contrôleur lit le brouillon du serveur et affiche l'avis d'un brouillon plus récent. L'utilisateur
l'utilise, ou garde les valeurs du formulaire, qui le remplacent alors. Un brouillon d'une autre version du formulaire
ne peut qu'être remplacé ; un brouillon disparu depuis est remplacé tout de suite ; un brouillon illisible est annoncé
comme un [échec](javascript.md#létat).

## Chiffrement

Chaque brouillon est scellé par `DraftSealer` dans un contexte qui nomme l'empreinte de son propriétaire et sa clé : un
brouillon scellé copié dans une autre ligne ne s'ouvre pas. Avec `server.encrypt` activé, `KeyManagementSealer` scelle
par le chiffrement d'enveloppe du composant KeyManagement de Symfony : une clé de données neuve par brouillon,
enveloppée par la clé maîtresse que nomme `server.key`, le contenu chiffré localement avec AES-256-GCM, le contexte
authentifié avec lui. Le brouillon scellé est enregistré en base64 : un octet de format, `3`, un octet d'algorithme, `1`
pour ce chiffrement d'enveloppe, tous deux authentifiés devant le contexte de sorte qu'un algorithme ultérieur arrive
comme un nouvel octet qu'aucun lecteur ne confond avec celui-ci, puis l'enveloppe. Un brouillon scellé avant la
0.4.0-alpha, l'enveloppe seule, s'ouvre toujours. L'enveloppe nomme sa clé maîtresse : les brouillons scellés
avant que `server.key` change s'ouvrent encore tant que le KMS détient l'ancienne clé. Un brouillon qui ne s'ouvre plus
— altéré, déplacé, sous une clé maîtresse que le KMS ne détient plus, ou pendant que le KMS est injoignable — est
supprimé à la lecture, sauf si une autre révision a été enregistrée entre-temps. Avec `server.encrypt: false`,
`PlainSealer` stocke en clair ce que les utilisateurs ont tapé.

## Expiration

Un brouillon est conservé `ttl` secondes après son dernier enregistrement. Un brouillon expiré se lit comme absent, et
un enregistrement par-dessus en commence un nouveau. Le brouillon expiré n'est retiré que s'il est encore celui qui a
été lu, par sa révision et son expiration : de deux enregistrements qui se croisent sur lui, le second répond `409` au
lieu de supprimer le premier. `phil:forms-autosave:purge` supprime les brouillons expirés :

```sh
bin/console phil:forms-autosave:purge
```

## La table

`phil_form_draft` : `owner` et `draft_key`, la clé primaire ; `revision` ; `payload`, le contenu scellé ; `saved_at` et
`expires_at`, en UTC, la seconde étant indexée pour la purge. Elle est mappée pour Doctrine quand le stockage serveur
est activé. Le stockage l'écrit par de simples requêtes sur sa connexion, qui laissent le gestionnaire d'entités ouvert
quand une course est perdue.

### Collation de la clé

**La clé se compare octet par octet**, comme PHP la compare. Une clé de brouillon mêle les casses — `DraftKey` accepte
des lettres des deux casses —, si bien que le brouillon `AbcdefghijklmnoP` et le brouillon `abcdefghijklmnop` sont deux
brouillons : aucun n'est lu, remplacé ou supprimé pour l'autre, et en enregistrer un n'échoue jamais sur la clé primaire
de l'autre. Les empreintes des propriétaires sont en hexadécimal minuscule, qui se compare de la même façon sous toute
collation ; elles prennent tout de même la collation binaire, pour que la clé de la table ne dépende jamais du serveur.

Avec le stockage Doctrine, `BinaryKeysListener` donne à `owner` et `draft_key` la collation binaire lorsque l'ORM charge
les métadonnées de `Draft` sur MySQL ou MariaDB ; le mappage lui-même reste le même sur toutes les plateformes. Sur
MySQL et MariaDB, ces colonnes prennent le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin`, selon la
plateforme de la connexion : la collation par défaut de MySQL 8, `utf8mb4_0900_ai_ci`, ignore la casse et les accents.
Les collations par défaut de PostgreSQL sont déterministes, égales seulement quand les octets le sont, et SQLite compare
les octets : leurs colonnes gardent la valeur par défaut.

#### Mise à niveau depuis 0.2

La table d'une installation 0.2 sur MySQL ou MariaDB gardait la collation de la connexion. `doctrine:migrations:diff`
écrit la migration qui amène `owner` et `draft_key` à `utf8mb4_bin` ; exécutez-la avec `doctrine:migrations:migrate`. À
la main, selon la plateforme :

```sql
-- MySQL and MariaDB
ALTER TABLE phil_form_draft
    MODIFY owner VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    MODIFY draft_key VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL;
-- PostgreSQL: nothing to run, the default collation is deterministic.
-- SQLite: nothing to run, the columns compare bytes.
```

Le changement ne fait que distinguer davantage les valeurs : aucune ligne existante ne brise la clé primaire. Sous
l'ancienne collation, deux brouillons dont les clés ne différaient que par la casse ne pouvaient pas être gardés tous
les deux : le second enregistrement recevait `409` et lisait le premier. Dès la migration, chacun est enregistré sous sa
propre clé.
