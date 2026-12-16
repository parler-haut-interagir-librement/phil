<!-- phil-dev source-sha256=d34edb944aff8ec087a6518fefcbbf4c4207c8e06369a73909d4c091b0f49114 -->
# Configuration

La configuration du bundle se trouve sous `phil_inbound_mail` :

```yaml
# config/packages/phil_inbound_mail.yaml
phil_inbound_mail:
    enabled: true
    trusted_servers: ['mx.example.org']
    unauthenticated: hold
    unknown_sender: hold
    sender_directory: App\Mail\Members
    scanner: Phil\UploadScan\Contract\Scanner
    on_scan_error: reject
    max_bytes: 26214400
    max_depth: 12
    public_suffix_list: '%kernel.project_dir%/var/public_suffix_list.dat'
    reply_secret: '%env(INBOUND_MAIL_REPLY_SECRET)%'
    store:
        type: filesystem
        directory: '%kernel.project_dir%/var/inbound-mail'
        encrypt: true
        key: inbound-mail
        kms: ~
        retention: P30D
    webhook:
        tolerance: 300
        ses:
            enabled: false
            http_client: http_client
    imap:
        enabled: true
        host: imap.example.org
        port: 993
        user: support@example.org
        password: '%env(INBOUND_MAIL_IMAP_PASSWORD)%'
        folder: INBOX
        delete: false
        limit: 50
    helpdesk:
        enabled: true
        queue: support
        requesters: App\Mail\Requesters
        subject_window: P90D
    routes:
        - { name: support, address: 'support@example.org', handler: App\Mail\SupportHandler }
        - { name: spaces, address: '*@spaces.example.org', handler: App\Mail\SpaceHandler }
```

| Option | Défaut | Ce qu'elle fait |
|---|---|---|
| `enabled` | `true` | Enregistre les services du bundle ; `false` n'en enregistre aucun. |
| `trusted_servers` | `[]` | Les identifiants de service d'authentification des serveurs de réception dont les `Authentication-Results` sont lus. |
| `unauthenticated` | `hold` | Ce que devient un message qu'aucun résultat de confiance n'authentifie : `hold` ou `reject`. Un échec DMARC est toujours rejeté. |
| `unknown_sender` | `hold` | Ce que devient un auteur authentifié que l'annuaire des expéditeurs ne connaît pas : `accept`, `hold` ou `reject`. |
| `sender_directory` | `null` | Le service d'un `SenderDirectoryInterface` ; sans lui, aucun auteur n'est cherché. |
| `scanner` | `null` | Le service d'un `Phil\UploadScan\Contract\Scanner` ; sans lui, chaque pièce jointe compte comme non analysée. |
| `on_scan_error` | `reject` | Une pièce jointe qui n'a pas pu être analysée : la rejeter (`reject`) ou l'accepter signalée (`accept_and_flag`) ; son message est retenu dans les deux cas. |
| `max_bytes` | `26214400` | Le plus gros message reçu, de 1 Kio à 64 Mio. |
| `max_depth` | `12` | La profondeur d'imbrication des parties d'un message, le message compris, de 2 à 64 ; un message plus profond est retenu pour `too_deeply_nested`. |
| `public_suffix_list` | `null` | Le fichier de la liste des suffixes publics, que l'application tient à jour ; DKIM et SPF s'alignent alors comme le fait l'alignement souple de DMARC. |
| `reply_secret` | `null` | Le secret des adresses de réponse signées, d'au moins 32 octets ; sans lui, aucune n'est écrite ni lue. |
| `store.type` | `filesystem` | `filesystem`, `memory` (tests seulement) ou `service`. |
| `store.service` | `null` | Le service d'un `RawMessageStoreInterface`, pour le type `service`. |
| `store.directory` | `%kernel.project_dir%/var/inbound-mail` | Le répertoire du magasin de fichiers. |
| `store.encrypt` | `true` | Si le magasin de fichiers scelle les messages au moyen du composant KeyManagement. |
| `store.key` | `null` | La clé maîtresse du KMS qui les scelle ; obligatoire tant qu'`encrypt` est actif. |
| `store.kms` | `null` | Le service d'un client de KeyManagement, comme `key_management.vault` ; sinon son client par défaut. |
| `store.retention` | `P30D` | Combien de temps un message brut est gardé, une durée ISO 8601 d'au moins une heure. |
| `webhook.tolerance` | `300` | Combien de secondes la signature d'un relais ou de Mailgun reste valide, dans un sens comme dans l'autre, de 30 à 3 600. |
| `webhook.ses.enabled` | `false` | Enregistre l'analyseur d'Amazon SES par SNS. |
| `webhook.ses.http_client` | `http_client` | Le service du client HTTP qui tire les certificats de SNS et confirme ses abonnements. |
| `imap.enabled` | `false` | Enregistre la boîte et `phil:inbound-mail:fetch`. |
| `imap.host`, `imap.user`, `imap.password` | | Le serveur, sur TLS implicite, son certificat vérifié, et le compte ; obligatoires. |
| `imap.port` | `993` | Le port du TLS implicite. |
| `imap.folder` | `INBOX` | Le dossier lu. |
| `imap.delete` | `false` | Si un message gardé est supprimé de la boîte, plutôt que marqué lu. |
| `imap.limit` | `50` | Combien de messages prend une lecture, de 1 à 1 000. |
| `helpdesk.enabled` | `false` | Enregistre `HelpdeskReplies`, qu'une route nomme comme traitement. |
| `helpdesk.queue` | `support` | La file où un courriel qui ne répond à aucune demande en ouvre une. |
| `helpdesk.requesters` | | Le service d'un `RequesterDirectoryInterface` ; obligatoire. |
| `helpdesk.subject_window` | `P90D` | Depuis quand une demande doit avoir changé pour prendre une réponse par son seul objet ; `null` ne range jamais par objet. |
| `routes` | `[]` | Les routes, essayées dans leur ordre : `name`, `address` (`local@domaine` ou `*@domaine`) et `handler`. |

Le nom d'une route compte de 1 à 64 lettres minuscules, chiffres, points, traits d'union ou soulignés, et il est
unique ; son adresse ne prend pas de sous-adresse, puisqu'elle les prend toutes ; son traitement est le service d'un
`InboundMailHandlerInterface`. Une route que le bundle ne peut pas employer arrête le conteneur avec sa raison.

La liste des suffixes publics est publiée à `https://publicsuffix.org/list/public_suffix_list.dat` ; le bundle ne la
télécharge jamais. Téléchargez-la avec l'application, une fois par semaine par exemple, et pointez
`public_suffix_list` sur le fichier : il est lu quand le récepteur est construit, et un fichier absent ou vide l'arrête
avec `InvalidPublicSuffixList`.
