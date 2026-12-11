<!-- phil-dev source-sha256=075a8a7fe5f95bc1853819320700f0ecec62142470ce6d05d1653c51906a4d7d -->
# Documents

## En-têtes

Chaque réponse porte `X-Robots-Tag: noindex` : les documents sont destinés aux logiciels, pas aux résultats de
recherche. Une réponse réussie dont le document ne fixe ni `max-age` ni `no-store` propre est `public` avec un
`max-age` de `cache_max_age`, et porte une empreinte de son corps comme `ETag` ; une requête qui la détient reçoit un
`304`. Les erreurs et les redirections gardent le `private, no-cache` de Symfony. Les routes sont sans état et aucun
document ne pose de témoin.

| Document | Type de média | CORS |
|---|---|---|
| `security.txt` | `text/plain; charset=utf-8` | non |
| `mta-sts.txt` | `text/plain; charset=utf-8` | non |
| `change-password` | un `302` | non |
| `webfinger` | `application/jrd+json` | `*`, erreurs comprises |
| `nodeinfo` | `application/json` | `*` |
| NodeInfo 2.1 | `application/json; profile="http://nodeinfo.diaspora.software/ns/schema/2.1#"` | `*` |
| `did.json` | `application/did+ld+json` avec un `@context`, sinon `application/did+json` | `*` |
| `did-configuration.json` | `application/json` | `*` |
| `atproto-did` | `text/plain; charset=utf-8` | `*` |
| `apple-app-site-association` | `application/json` | non |
| `assetlinks.json` | `application/json` | non |
| `documents` | `content_type` | `cors` |

## security.txt

RFC 9116. Les commentaires de `security_txt.comments` d'abord, chacun après un `#` ; puis les champs dans l'ordre de
la RFC, un par ligne, `Contact` en premier, `Expires` en UTC, `Preferred-Languages` sur une seule ligne ; puis les
champs que le registre de l'IANA ajoute à la RFC, `CSAF` et `Bug-Bounty` :

```text
# Report a flaw to us before you publish it.
Contact: mailto:security@example.com
Expires: 2027-06-30T00:00:00Z
Preferred-Languages: fr, en
Canonical: https://example.com/.well-known/security.txt
CSAF: https://example.com/.well-known/csaf/provider-metadata.json
Bug-Bounty: False
```

### Les champs du registre de l'IANA

Le registre des champs de security.txt, mis à jour pour la dernière fois le 2026-03-07, compte dix champs ; le bundle
écrit chacun d'eux, et `SecurityTxt::FIELDS` les énumère. Un test compare cette liste au registre et échoue quand un
champ manque.

| Champ | Option | Fois | Source |
|---|---|---|---|
| `Acknowledgments` | `acknowledgments` | autant que voulu | RFC 9116 |
| `Canonical` | `canonical` | autant que voulu | RFC 9116 |
| `Contact` | `contact` | une ou plus | RFC 9116 |
| `CSAF` | `csaf` | autant que voulu | OASIS CSAF 2.0 : le `provider-metadata.json` des avis de sécurité du site |
| `Expires` | `expires` | une | RFC 9116 |
| `Encryption` | `encryption` | autant que voulu | RFC 9116 |
| `Hiring` | `hiring` | autant que voulu | RFC 9116 |
| `Policy` | `policy` | autant que voulu | RFC 9116 |
| `Preferred-Languages` | `preferred_languages` | une au plus | RFC 9116 |
| `Bug-Bounty` | `bug_bounty` | une au plus | CERT Guide to Coordinated Vulnerability Disclosure : `True` quand les personnes qui signalent peuvent être payées, `False` quand elles ne le peuvent pas |

Le texte est écrit à la construction du conteneur. La RFC 9116 recommande une signature OpenPGP en clair : le bundle
ne détient aucune clé, et l'application signe le texte avec le `SecurityTxtSigner` qu'elle nomme dans
`security_txt.signer`. Les commentaires font partie de ce texte : ils viennent donc avant la signature et sont signés
avec les champs.

### L'expiration comme vérification de santé

Quand phil/monitoring-bundle est installé, le bundle enregistre `SecurityTxtExpiryCheck`, la vérification
`security_txt` de la santé du site, étiquetée `phil_monitoring.health_check`. Elle lit le champ `Expires` du fichier
sur le service `clock` :

| Temps restant | État | Résumé |
|---|---|---|
| Plus de `security_txt.expiry_warning_days` jours | en service | `Expires on 2027-06-30T00:00:00+00:00.` |
| Ce nombre de jours ou moins | dégradé | `The security.txt expires on 2027-06-30T00:00:00+00:00, in 12 days.` |
| Aucun | hors service | `The security.txt expired on 2027-06-30T00:00:00+00:00.` |

Les jours restants sont arrondis vers le haut. Un conteneur qui tourne encore après la date échoue donc à la
vérification, et la disponibilité du site avec elle, au lieu de servir un fichier expiré. Sans phil/monitoring-bundle,
aucune vérification n'est enregistrée.

## mta-sts.txt

RFC 8461. La politique MTA-STS du domaine de courriel : les serveurs de courriel qui lui écrivent doivent joindre ses
hôtes MX par TLS avec un certificat valide (`enforce`), seulement signaler quand ils ne le peuvent pas (`testing`), ou
oublier la politique (`none`). Les lignes finissent par CRLF, comme la RFC les écrit :

```text
version: STSv1
mode: enforce
mx: mail.example.com
mx: *.example.net
max_age: 604800
```

Les expéditeurs vont chercher la politique à `https://mta-sts.<domaine>/.well-known/mta-sts.txt`, sans suivre de
redirection : le site qui active `mta_sts` répond sur cet hôte, avec un certificat valide pour lui. Ils ne la cherchent
que si le domaine publie un enregistrement TXT `_mta-sts`, `v=STSv1; id=…`, dont l'`id` change chaque fois que la
politique change ; le bundle sert le fichier, le DNS reste celui du domaine. phil/mail-auth-check vérifie les
enregistrements d'un expéditeur.


L'URL bien connue du W3C pour changer de mot de passe : un `302` vers la route ou l'URL de la configuration, pour que
les gestionnaires de mots de passe envoient leurs utilisateurs à la bonne page.

## gpc.json

Le Global Privacy Control du W3C permet à un site de dire, à `/.well-known/gpc.json`, qu'il respecte le signal `Sec-GPC`
qu'envoient les navigateurs :

```json
{"gpc":true,"lastUpdate":"2026-11-21"}
```

Le document est servi en `application/json`, avec CORS, seulement tant que le noyau enregistre phil/privacy-bundle, qui
refuse toute catégorie facultative de consentement à un navigateur qui envoie le signal ; le bundle le détecte parmi les
bundles du noyau, et ne l'exige pas. `lastUpdate` est `gpc.last_update` de la configuration : changez-le quand ce que le
site fait du signal change. Un site qui respecte le signal d'une autre façon sert son propre document avec `documents`.

## tdmrep.json

Le protocole TDMRep (groupe communautaire du W3C, rapport final du 2024-05-10) permet à un titulaire de droits de dire,
à `/.well-known/tdmrep.json`, si la fouille de textes et de données de son contenu est réservée, comme le permet
l'article 4 de la directive européenne 2019/790, entraînement d'IA compris, et sous quelle politique la fouille peut
faire l'objet d'une licence :

```json
[{"location":"/images/free/*","tdm-reservation":0},{"location":"/","tdm-reservation":1,"tdm-policy":"https://example.com/policies/tdm.json"}]
```

Les règles viennent de `tdmrep.rules`, dans leur ordre : un agent applique la première dont le `location` correspond au
chemin d'une ressource, donc les plus précises viennent d'abord ; un chemin qu'aucune règle ne couvre n'est ni réservé
ni libre. Chaque règle est vérifiée à la construction du conteneur : un emplacement qui n'est pas un motif de chemin,
une politique qui n'est pas une URL `https://` ou qui accompagne une règle qui ne réserve rien, et deux règles d'un même
emplacement, que les agents n'appliqueraient jamais toutes les deux, sont refusés. Le document est servi en
`application/json`, avec CORS.

Les en-têtes `tdm-reservation` et `tdm-policy` d'une réponse, et les éléments `<meta>` d'une page, l'emportent sur le
fichier pour cette ressource ; phil/licensing-bundle les écrit pour chaque œuvre qui déclare sa propre réserve.

## WebFinger

RFC 7033 : voir [WebFinger](webfinger.md).

## NodeInfo

`/.well-known/nodeinfo` renvoie au document 2.1 par son URL absolue, générée par le routeur :

```json
{"links":[{"rel":"http://nodeinfo.diaspora.software/ns/schema/2.1","href":"https://example.com/nodeinfo/2.1"}]}
```

Le document 2.1 contient la version, le logiciel, les protocoles, les services, `openRegistrations`, l'utilisation
(les nombres que dit le fournisseur, aucun par défaut) et les métadonnées. Le fournisseur est interrogé à chaque
requête.

## did.json et did-configuration.json

`did.json` est le document DID de l'identifiant `did:web` du site, tel que donné. `did-configuration.json` suit la
DIF Well Known DID Configuration : son `@context` et ses `linked_dids`, les attestations de lien de domaine de la
configuration dans leur ordre, puis celles des fichiers. Le bundle sert les deux tels que donnés et ne vérifie aucune
signature.

## atproto-did

L'AT Protocol prouve un identifiant par son domaine : le DID, en texte brut, sans saut de ligne. La configuration nomme
le DID propre au site et le DID d'autres hôtes ; l'hôte de la requête, en minuscules, le choisit, sinon c'est celui du
site ; un hôte sans l'un ni l'autre donne un `404`.

## apple-app-site-association et assetlinks.json

Servis à leur adresse exacte, sans redirection et en `application/json`, comme l'exigent iOS et Android. Les
déclarations Android sont celles de `android_apps` (`relation` et une cible `android_app`), puis `statements` tel que
donné.

## Documents fixes

Chaque entrée de `documents` est servie à son chemin avec son type de média, à partir d'une chaîne ou d'un fichier lu à
la construction du conteneur.
