<!-- phil-dev source-sha256=9dc11370818bb490b20abd7f0c0f2c62341273cfb1189128efb059b84da51a15 -->
# Configuration

Un exemple, avec chaque document activé ; les valeurs par défaut sont dans les tableaux ci-dessous.

```yaml
phil_well_known:
    cache_max_age: 3600
    security_txt:
        contact: ['mailto:security@example.com', 'https://example.com/security']
        expires: '2027-06-30T00:00:00Z'
        encryption: ['https://example.com/pgp-key.txt']
        acknowledgments: ['https://example.com/hall-of-fame']
        preferred_languages: [fr, en]
        canonical: ['https://example.com/.well-known/security.txt']
        policy: ['https://example.com/disclosure']
        hiring: ['https://example.com/jobs']
        csaf: ['https://example.com/.well-known/csaf/provider-metadata.json']
        bug_bounty: false
        comments: ['Report a flaw to us before you publish it.']
        signer: App\Security\GpgSigner
        expiry_warning_days: 30
    mta_sts:
        mode: enforce
        mx: [mail.example.com, '*.example.net']
        max_age: 604800
    change_password:
        route: account_password
        parameters: { tab: security }
    gpc:
        last_update: '2026-11-21'
    tdmrep:
        rules:
            - { location: '/images/free/*', reservation: false }
            - { location: '/', policy: 'https://example.com/policies/tdm.json' }
    webfinger:
        resources:
            'acct:contact@example.com':
                aliases: ['https://example.com/']
                properties: { 'http://schema.org/name': Example }
                links:
                    - { rel: 'http://webfinger.net/rel/profile-page', type: text/html, href: 'https://example.com/' }
    nodeinfo:
        path: /nodeinfo/2.1
        software: { name: example, version: 1.4.0, repository: 'https://example.com/code' }
        protocols: [activitypub]
        services: { inbound: [], outbound: [rss2.0] }
        open_registrations: false
        metadata: { nodeName: Example }
        provider: App\Federation\NodeInfo
    did:
        file: '%kernel.project_dir%/config/well-known/did.json'
    did_configuration:
        files: ['%kernel.project_dir%/config/well-known/domain-linkage.jwt']
    atproto:
        did: 'did:plc:ewvi7nxzyoun6zhxrhs64oiz'
        hosts: { 'alice.example.com': 'did:plc:4c6myh2vbevdtl3jb5zn6s7a' }
    apple_app_site_association:
        document:
            applinks: { details: [{ appIDs: [ABCDE12345.com.example.app], components: [{ '/': '/events/*' }] }] }
    asset_links:
        android_apps:
            - package_name: com.example.app
              sha256_cert_fingerprints: ['14:6D:E9:83:C5:73:06:50:D8:EE:B9:95:2F:34:FC:64:16:A0:83:42:E6:1D:BE:A8:8A:04:96:B2:3F:CF:44:E5']
    documents:
        'matrix/server':
            content: '{"m.server": "matrix.example.com:443"}'
            content_type: application/json
            cors: true
```

Une section est activée par n'importe laquelle de ses clés, par `true` ou par `enabled: true` ; `enabled: false` la
désactive et garde ses valeurs, qui sont quand même vérifiées.

| Option | Valeur par défaut | Rôle |
|---|---|---|
| `cache_max_age` | `3600` | Les secondes pendant lesquelles les navigateurs et les caches partagés peuvent garder une réponse réussie ; `0` ne la laisse dans aucun ([Documents](documents.md#en-têtes)) |

## security_txt

| Option | Valeur par défaut | Rôle |
|---|---|---|
| `contact` | `[]` | Des URI `mailto:`, `tel:` ou `https://` ; au moins une |
| `expires` | `null` | Obligatoire : une date comme `2027-06-30` ou `2027-06-30T00:00:00Z`, lue en UTC sans décalage, dans le futur à la construction du conteneur ; une date relative comme `+1 year` est refusée |
| `encryption` | `[]` | Des URI `https://`, `dns:` ou `openpgp4fpr:` de la clé avec laquelle les signalements sont chiffrés |
| `acknowledgments` | `[]` | Des URL `https://` de la page qui remercie les personnes qui signalent |
| `preferred_languages` | `[]` | Des étiquettes de langue, écrites sur une seule ligne |
| `canonical` | `[]` | Des URL `https://` où le fichier est publié |
| `policy` | `[]` | Des URL `https://` de la politique de divulgation |
| `hiring` | `[]` | Des URL `https://` d'emplois en sécurité |
| `csaf` | `[]` | Des URL `https://` du `provider-metadata.json` des avis CSAF du site, finissant par `/provider-metadata.json` |
| `bug_bounty` | `null` | `true` écrit `Bug-Bounty: True`, les personnes qui signalent peuvent être payées ; `false` écrit `Bug-Bounty: False` ; `null` omet le champ |
| `comments` | `[]` | Des lignes écrites en tête, chacune après un `#` |
| `signer` | `null` | L'identifiant d'un service `SecurityTxtSigner` ; le fichier est servi signé par lui |
| `expiry_warning_days` | `30` | De 1 à 365 : les jours avant `Expires` à partir desquels la vérification de santé est dégradée ([Documents](documents.md#lexpiration-comme-vérification-de-santé)) |

Aucune valeur ne contient d'espace ni de caractère de contrôle, et aucune ne dépasse 2 048 octets. Un commentaire
contient des espaces, mais aucun caractère de contrôle (C0, DEL ou C1) ni séparateur de ligne ou de paragraphe (U+2028,
U+2029), et il est en UTF-8. La RFC 9116 conseille un `Expires` à moins d'un an : un déploiement qui le renouvelle renouvelle le fichier. Comme la date est
vérifiée à la construction du conteneur, un conteneur construit avant la date et gardé après elle sert un fichier
expiré ; le reconstruire échoue.

## mta_sts

| Option | Valeur par défaut | Rôle |
|---|---|---|
| `mode` | `testing` | `enforce`, `testing` ou `none` |
| `mx` | `[]` | Les hôtes MX auxquels les expéditeurs peuvent livrer : un nom d'hôte comme `mail.example.com`, ou `*.` et un domaine pour les hôtes d'un niveau sous lui ; gardés en minuscules. Au moins un, sauf en mode `none` |
| `max_age` | `604800` | De 0 à 31 557 600 : les secondes pendant lesquelles les expéditeurs gardent la politique |

`testing` est la valeur par défaut, le mode par lequel la RFC 8461 conseille de commencer : les expéditeurs signalent
les échecs et livrent quand même. Voir [Documents](documents.md#mta-ststxt).

## change_password

| Option | Valeur par défaut | Rôle |
|---|---|---|
| `route` | `null` | La route de la page où un utilisateur change son mot de passe |
| `parameters` | `[]` | Les paramètres de cette route |
| `url` | `null` | Ou une URL : `https://`, ou un chemin qui commence par `/` mais pas par `//` |

L'une de `route` et `url` est obligatoire.

## gpc

| Option | Valeur par défaut | Rôle |
|---|---|---|
| `enabled` | `true` | `false` ne sert aucun `gpc.json` |
| `last_update` | `null` | La date à laquelle l'énoncé a changé pour la dernière fois, une date complète (full-date) de la RFC 3339 comme `2026-11-21` ; une date suivie d'une heure, ou un jour que le calendrier n'a pas, est refusée |

Contrairement aux autres sections, `gpc` est activée par défaut, et sert son document dès que deux conditions sont
réunies : `last_update` est donné, et le noyau enregistre phil/privacy-bundle, qui respecte le signal. Sans ce bundle,
aucune route n'est ajoutée. Voir [Documents](documents.md#gpcjson).

## tdmrep

| Option | Valeur par défaut | Rôle |
|---|---|---|
| `rules` | `[]` | Les règles, dans leur ordre ; au moins une, 1 000 au plus, une par emplacement |
| `rules[].location` | obligatoire | Un motif de chemin qui commence par `/` : `*` correspond à n'importe quels caractères, `$` termine le motif ; un `$` ou un `*` du chemin s'écrit `%24` ou `%2A` |
| `rules[].reservation` | `true` | Si la fouille de textes et de données des chemins correspondants est réservée ; `false` dit qu'elle ne l'est pas |
| `rules[].policy` | `null` | L'URL `https://` de la politique TDM sous laquelle la fouille peut faire l'objet d'une licence ; seulement avec une réserve |

Les agents appliquent la première règle dont l'emplacement correspond à un chemin : écrivez les plus précises
d'abord. Voir [Documents](documents.md#tdmrepjson).

## webfinger

| Option | Valeur par défaut | Rôle |
|---|---|---|
| `resources` | `{}` | Des ressources fixes, indexées par une URI `acct:` ou `https:`, avec `subject`, `aliases`, `properties` et `links` (`rel`, `type`, `href`, `template`, `titles`, `properties`) |

Une clé est lue comme une ressource : son schéma et son hôte sont écrits en minuscules, comme les requêtes. Voir
[WebFinger](webfinger.md).

## nodeinfo

| Option | Valeur par défaut | Rôle |
|---|---|---|
| `path` | `/nodeinfo/2.1` | Où le document 2.1 est servi : un chemin absolu |
| `software` | `phil`, `0.1.0` | `name`, `version`, `repository` et `homepage`, quand aucun fournisseur ne les dit |
| `protocols` | `[activitypub]` | Des protocoles du schéma 2.1 ; au moins un |
| `services.inbound`, `services.outbound` | `[]` | Des services du schéma 2.1 |
| `open_registrations` | `false` | Si le site accepte de nouveaux utilisateurs, quand aucun fournisseur ne le dit |
| `metadata` | `{}` | Des métadonnées libres, un tableau associatif, quand aucun fournisseur ne les dit |
| `provider` | `null` | L'identifiant d'un service `NodeInfoProvider`, qui dit alors le logiciel, l'utilisation, les inscriptions et les métadonnées |

## did et apple_app_site_association

| Option | Valeur par défaut | Rôle |
|---|---|---|
| `document` | `null` | Le document, en tableau associatif |
| `file` | `null` | Ou un fichier JSON qui le contient, lu à la construction du conteneur et surveillé pour ses modifications |

L'un des deux est obligatoire. L'`id` du document DID est un identifiant `did:web`.

## did_configuration

| Option | Valeur par défaut | Rôle |
|---|---|---|
| `linked_dids` | `[]` | Des attestations de lien de domaine : des JWT, ou des attestations JSON-LD en tableaux associatifs |
| `files` | `[]` | Des fichiers qui contiennent chacun une attestation : un JWT, ou un objet JSON |

Au moins une attestation est obligatoire. Le bundle sert les attestations ; il ne les émet ni ne les vérifie.

## atproto

| Option | Valeur par défaut | Rôle |
|---|---|---|
| `did` | `null` | Le DID de l'identifiant propre au site |
| `hosts` | `{}` | Le DID d'autres hôtes pour lesquels le site répond, comme des identifiants sur des sous-domaines |

Au moins un DID est obligatoire.

## asset_links

| Option | Valeur par défaut | Rôle |
|---|---|---|
| `android_apps` | `[]` | `package_name`, `sha256_cert_fingerprints` (32 octets en hexadécimal majuscule, séparés par des deux-points) et `relations`, `delegate_permission/common.handle_all_urls` par défaut |
| `statements` | `[]` | D'autres déclarations, écrites telles qu'elles sont servies |

Au moins une application ou une déclaration est obligatoire.

## documents

Indexés par leur chemin sous `/.well-known/`, comme `matrix/server`.

| Option | Valeur par défaut | Rôle |
|---|---|---|
| `content` | `null` | Le corps |
| `file` | `null` | Ou un fichier qui le contient, lu à la construction du conteneur |
| `content_type` | | Obligatoire : son type de média |
| `cors` | `false` | Si les navigateurs d'autres sites peuvent le lire |
