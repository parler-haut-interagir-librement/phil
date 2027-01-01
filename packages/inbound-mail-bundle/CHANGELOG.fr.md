<!-- phil-dev source-sha256=b8082a816eca0bbae89b1cf0237e84a659a546af59544fbe7762fce8e697ba4e -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/inbound-mail-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.3-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/helpdesk-bundle` 0.6, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.5.

### Corrigé

- Une réponse écrite entre les lignes citées est gardée en entier, avec les citations auxquelles elle répond :
  `ReplyExtractor` la coupait au premier `On … wrote:` ou `Le … a écrit :`, et la suite n'arrivait jamais dans la
  demande, sans aucun signe.
- `HelpdeskReplies` range une seule fois un courriel sans `Message-ID`, ou dont le service d'assistance ne peut pas noter
  le `Message-ID`, qu'un worker arrêté remet de nouveau : il note la clé du message à la place.

## 0.1.2-alpha - 2026-12-29

### Sécurité

- Refuse `phil/helpdesk-bundle` avant la 0.5.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

### Modifié

- Exige `symfony/event-dispatcher` : le bundle émet des événements, et rien ne les émettait dans une application qui ne
  l'avait pas.

## 0.1.1-alpha - 2026-12-26

### Modifié

- Les dépendances de développement prennent `phil/conversation-bundle` 0.3, sa dernière version de sécurité, et aucune
  plus ancienne.
- Les dépendances de développement prennent `phil/helpdesk-bundle` 0.4, la version mineure qu'ouvre sa branche
  principale, et aucune plus ancienne.
- Les dépendances de développement acceptent `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale,
  ainsi que 0.5.
- Les dépendances de développement nomment `phil/user-blocks` 0.1.

### Corrigé

- Un courriel au service d'assistance dont le traitement échouait à mi-chemin recevait deux réponses, ou ouvrait deux
  demandes, à son retour, et deux workers avec le même courriel le rangeaient chacun. `HelpdeskReplies` note le courriel
  avec sa réponse ou sa demande, les deux ou aucun.
- La réponse d'un demandeur qui avait quitté la conversation de sa demande échouait à chaque fois. Elle est rangée, et
  l'y ramène.

### Sécurité

- Refuse `phil/helpdesk-bundle` avant la 0.4.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.
- Exige au moins `phil/mime-reader` 0.2.0-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées. Un message écrit pour cacher une pièce jointe à l'analyse est maintenant retenu comme `truncated`, ou sa
  pièce jointe est trouvée et analysée.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `InboundMailReceiver`, le port de chaque entrée : un message brut gardé sous sa clé, lu par phil/mime-reader,
  acheminé, trié et remis au traitement de sa route sous forme de `Delivery`, livré ou retenu, avec un `Receipt` de son
  issue.
- Des clés tirées du `Message-ID` et des destinataires, pour qu'un message relevé ou posté deux fois soit traité une
  fois.
- Des routes par adresse avec chaque sous-adresse, ou par domaine, essayées dans leur ordre.
- Le tri : messages `Auto-Submitted` ignorés ; `Authentication-Results` lus des seuls serveurs de confiance (RFC 8601,
  commentaires et guillemets, bornés, fuzzés), un échec DMARC rejeté, un message que rien n'authentifie retenu ou
  rejeté, DKIM et SPF alignés sur le seul domaine de l'auteur ou un parent ; un annuaire des expéditeurs ; messages
  coupés par une limite retenus ; pièces jointes analysées par phil/upload-scan, une pièce infectée rejetant son
  message.
- Des adresses de réponse signées (`local+r-<fil>-<signature>@domaine`) qui donnent son fil à une réponse, une adresse
  contrefaite étant retenue.
- Le texte de la réponse sans le message cité ni la signature, en anglais et en français, fuzzé.
- `FilesystemRawMessageStore`, un fichier par clé lié à sa place, scellé par `KeyManagementSealer` au moyen du
  composant KeyManagement de Symfony, et `InMemoryRawMessageStore`.
- `phil:inbound-mail:receive`, le tube du serveur de courrier, qui répond dans les codes de `sysexits.h`, et
  `phil:inbound-mail:incinerate`, qui retire les messages plus vieux que la rétention.
- `RawMimeRequestParser` sur le composant Webhook de Symfony, pour les envois signés d'un relais lus jusqu'à leur
  plafond par phil/safe-http, le message gardé avant la réponse et l'événement distant ne portant que sa clé ;
  `InboundMailConsumer`, qui le traite.
- `PostmarkRequestParser`, `MailgunRequestParser` et `SesRequestParser`, les webhooks de Postmark, du transfert du
  message entier de Mailgun, signé, et d'Amazon SES par SNS, ses signatures (versions 1 et 2) et ses sujets permis
  vérifiés, ses certificats tirés des seuls hôtes d'Amazon, ses abonnements confirmés ; `KeptEvent`.
- `ImapMailbox` sur TLS implicite, sans l'extension IMAP de PHP, derrière `MailboxInterface`, et
  `phil:inbound-mail:fetch`, qui garde, marque lu ou supprime, puis traite.
- Des messages notés traités par le magasin : un message dont le traitement a échoué est traité de nouveau quand il
  revient, et `phil:inbound-mail:replay` traite de nouveau des messages par clé, ou ceux qui ne l'ont jamais été.
- `PublicSuffixList`, lue du fichier que nomme `public_suffix_list`, pour l'alignement souple de DMARC par domaine
  organisationnel, les domaines internationalisés sous leur forme ASCII.
- Le motif `too_deeply_nested`, distinct de `truncated`, sous `max_depth`.
- Les pièces jointes d'un message transféré analysées, chacune avec sa provenance : les `ForwardedMessage` par
  lesquels elle est passée.
- `ThreadSubject` et `InboundMessage::threadSubject()`, un objet sans ses préfixes de réponse et de transfert.
- L'événement `InboundMailScreened`, avec la clé, l'issue, la route et les raisons seulement.
- `HelpdeskReplies`, un traitement prêt à l'emploi qui range le courrier de l'adresse d'un service d'assistance dans les
  demandes de phil/helpdesk-bundle : par une adresse de réponse signée, `In-Reply-To` ou `References`, ou probablement
  par son objet dans une fenêtre, ce qu'annonce `RequestFoundBySubject` ; sinon il ouvre une demande (VA22, Q14).
- La configuration `phil_inbound_mail`, et sa documentation dans `doc/`, avec son miroir français.
- La recette Flex dans `recipe/0.1` : le bundle enregistré et `config/packages/phil_inbound_mail.yaml`, avec la clé
  `inbound-mail` et le client KeyManagement qu'il lui faut, et ses serveurs de confiance et ses routes en commentaire.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.

### Sécurité

- Refuse `symfony/http-foundation` et `symfony/webhook` avant la 8.2.2 quand ils sont installés : le paquet s'en sert à
  l'exécution quand l'application les a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les
  versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603`
  (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/webhook` `CVE-2026-149651`.
- Exige `phil/upload-scan` 0.1.2-alpha ou plus récent, sa dernière version de sécurité.
