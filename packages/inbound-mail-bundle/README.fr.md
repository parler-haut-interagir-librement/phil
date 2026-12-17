<!-- phil-dev source-sha256=1a0af3660e84c574a8d2dc20401b2f7a611e61a661f968c3fd2c2efcc2c12e95 -->
# phil/inbound-mail-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/inbound-mail-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/inbound-mail-bundle)

**Faire du courriel que les gens envoient un contenu : d'un serveur de courrier, d'IMAP, de Postmark, de Mailgun ou de
SES, vérifié par DMARC, analysé, réponses rattachées à leur fil, livré ou retenu.**

phil/inbound-mail-bundle reçoit les courriels que les gens envoient à une application — une réponse à une
notification, un message à une adresse de soutien, une publication dans un espace — et remet chaque message au service
de l'application qui en crée quelque chose. Les messages sont lus par `phil/mime-reader`, qui ne lève jamais
d'exception sur un message hostile et s'en tient à ses limites.

Un message brut entre par un seul port, `InboundMailReceiver`, depuis le **tube** d'un serveur de courrier (Postfix,
Exim, un fichier `.forward`) par `phil:inbound-mail:receive`, depuis une **boîte IMAP** relevée par
`phil:inbound-mail:fetch`, ou depuis un **webhook** du composant Webhook de Symfony : le post signé d'un relais,
**Postmark**, **Mailgun** ou **Amazon SES** par SNS. Il est **gardé sous sa clé** — son `Message-ID` avec ses
destinataires —, pour qu'un message relevé ou posté deux fois soit traité une fois, **scellé** par le composant
KeyManagement de Symfony, et **incinéré** après une durée de rétention réglée. Un message dont le traitement a échoué
est traité de nouveau quand il revient, et `phil:inbound-mail:replay` reprend ceux qui n'ont jamais été traités.

Des **routes** déclarées envoient chaque message à un traitement, par adresse (`support@example.org`, avec chaque
sous-adresse `support+nimporte@`) ou par domaine (`*@example.org`). Avant que le traitement le voie, le message est
**trié** :

- les résultats SPF, DKIM et DMARC d'`Authentication-Results` ne sont lus que des serveurs de réception auxquels
  l'application fait confiance ; un échec DMARC est rejeté, et un message que rien n'authentifie est retenu ou rejeté ;
  avec la **liste des suffixes publics**, DKIM et SPF s'alignent comme le fait l'alignement souple de DMARC ;
- un auteur inconnu de l'annuaire des expéditeurs de l'application est retenu, rejeté ou accepté, selon la
  configuration ;
- une **adresse de réponse signée** (`support+r-<fil>-<signature>@`) donne le fil auquel appartient une réponse, même
  quand le logiciel de courrier a perdu `In-Reply-To` ; une adresse contrefaite est retenue ;
- chaque pièce jointe passe par `phil/upload-scan`, celles d'un **message transféré** aussi, chacune avec le message
  dont elle vient : un fichier infecté rejette son message, un fichier qui n'a pas pu être analysé le retient ;
- un message coupé par une limite est retenu, et un message **trop imbriqué** l'est pour ce motif à lui ;
- un message envoyé par un programme (`Auto-Submitted`) est ignoré, ce qui coupe les boucles de réponses automatiques.

Le traitement reçoit le message lu — auteur, objet, fil, texte, la **réponse** sans le message cité ni la signature, en
anglais ou en français, HTML, pièces jointes analysées, verdict, l'objet de son fil — et s'il est **retenu**, pour créer
un brouillon ou une entrée de la file de modération plutôt qu'un contenu publié. Chaque issue est diffusée comme un
événement PSR-14 qui ne porte que la clé. `HelpdeskReplies`, prêt à l'emploi, range le courrier de l'adresse d'un
service d'assistance dans les demandes de phil/helpdesk-bundle, une réponse qui a perdu ses en-têtes **probablement par
son objet**.

## État

| Partie | État |
|---|---|
| `PhilInboundMailBundle` et sa configuration `phil_inbound_mail` | Implémenté et testé |
| Le port `InboundMailReceiver` : garder, lire, acheminer, trier, remettre à un traitement | Implémenté et testé |
| Entrée par le tube d'un serveur de courrier, `phil:inbound-mail:receive`, avec les codes de `sysexits.h` | Implémenté et testé |
| Entrée par relais signé sur le composant Webhook de Symfony, message gardé avant la réponse et traité par sa clé | Implémenté et testé |
| Routes par adresse, sous-adresse et domaine | Implémenté et testé |
| `Authentication-Results` de confiance (RFC 8601) : SPF, DKIM, DMARC, alignement sur le domaine de l'auteur, fuzzé | Implémenté et testé |
| Annuaire des expéditeurs, adresses de réponse signées, `Auto-Submitted` | Implémenté et testé |
| Pièces jointes analysées par `phil/upload-scan` | Implémenté et testé |
| Texte de la réponse sans le message cité ni la signature, anglais et français, fuzzé | Implémenté et testé |
| Messages bruts gardés par clé, scellés par le composant KeyManagement de Symfony, incinérés après la rétention | Implémenté et testé |
| Webhooks de Postmark, de Mailgun et d'Amazon SES par SNS, signatures et abonnements vérifiés | Implémenté et testé |
| Une boîte IMAP sur TLS, `phil:inbound-mail:fetch`, sans l'extension IMAP de PHP | Implémenté et testé |
| Liste des suffixes publics pour l'alignement souple de DMARC | Implémenté et testé |
| Messages notés traités, traités de nouveau quand ils reviennent, `phil:inbound-mail:replay` | Implémenté et testé |
| « Trop imbriqué » distingué ; pièces jointes des messages transférés avec leur provenance | Implémenté et testé |
| `HelpdeskReplies` pour phil/helpdesk-bundle, une réponse trouvée par ses en-têtes, son adresse signée ou probablement son objet | Implémenté et testé |
| Le webhook de SendGrid ; un message que SES a rangé dans S3 | Non écrit : un relais poste le message brut, ou l'application ajoute son propre analyseur |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, la clé du KMS, le serveur de courrier ou le relais. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Recevoir du courrier](doc/fr/receiving.md) | Les entrées, la clé et le magasin, les routes, le tri, les adresses de réponse, le message que reçoit un traitement, les événements. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à écrire ou à remplacer, les événements, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests et cibles de fuzzing du bundle, et comment tester un traitement. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```sh
composer require phil/inbound-mail-bundle
```

```php
// config/bundles.php
Phil\InboundMailBundle\PhilInboundMailBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_inbound_mail.yaml
phil_inbound_mail:
    trusted_servers: ['mx.example.org']
    store:
        key: inbound-mail
    routes:
        - { name: support, address: 'support@example.org', handler: App\Mail\SupportHandler }
```

```php
use Phil\InboundMailBundle\Application\Contract\InboundMailHandlerInterface;
use Phil\InboundMailBundle\Application\Delivery;

final class SupportHandler implements InboundMailHandlerInterface
{
    public function handle(Delivery $delivery): void
    {
        $message = $delivery->message;
        // create a ticket from $message->reply, once per $message->key;
        // held when $delivery->held, for a moderator
    }
}
```

```text
# Postfix master.cf
inbound unix - n n - - pipe
  flags=FR user=app argv=/srv/app/bin/console phil:inbound-mail:receive --recipient=${recipient}
```

## Prérequis

PHP 8.5 ou plus récent avec sodium et mbstring, Symfony 8.2.2 ou plus récent avec son composant KeyManagement,
phil/mime-reader et phil/upload-scan ; symfony/webhook et phil/safe-http pour les webhooks, un client HTTP et openssl pour
celui de SES ; phil/helpdesk-bundle pour `HelpdeskReplies`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
