<!-- phil-dev source-sha256=0a3ed14398620ed95c563c4926c18ba71a2bddca98ce2c14e7b62c0009ad98bc -->
# phil/sms-bundle

**Envoi et réception de SMS sur symfony/notifier : segments comptés avant l'envoi, STOP, START et HELP lus à la
réception, consentement retiré aussitôt et gardé en preuve, rapports des fournisseurs lus par webhook.**

phil/sms-bundle envoie les textos par le **texter** de `symfony/notifier`, quel que soit le transport choisi par
l'application — Twilio, Vonage, Brevo, OVHcloud ou un autre. Avant qu'un texto parte, le bundle vérifie ce que
demandent la loi et la facture : le numéro appartient à un plan de numérotation et c'est un numéro **mobile** (lu par
`phil/phone`), son titulaire **n'a pas retiré son consentement**, et le texto ne prend pas plus de **segments** que
permis. Les segments sont comptés comme les réseaux les facturent — 160 caractères en GSM-7, 153 chacun une fois
concaténés, 70 et 67 en UCS-2 — et les caractères qui ont fait passer un texto en UCS-2 sont nommés, pour qu'un
formulaire avertisse avant qu'un seul `ô` double le coût.

À la réception, le bundle lit les **mots-clés** par lesquels un destinataire répond : **STOP**, **ARRÊT** et leurs
semblables retirent le consentement aussitôt, le message gardé en preuve, comme le demandent la Loi canadienne
anti-pourriel et la TCPA ; **START** le redonne ; **HELP** et **AIDE** demandent qui écrit. Chaque mot-clé peut recevoir
une réponse à lui. Les rapports qu'un fournisseur envoie à un webhook de `symfony/webhook` sont lus aussi :
`SmsEvent::UNSUBSCRIBED` retire le consentement, et une livraison, un échec ou un clic part en événement.

Les changements de consentement vivent dans un magasin derrière une interface : une table d'une connexion Doctrine, le
magasin de l'application, ou la mémoire hors production seulement. Les heures calmes, l'envoi promotionnel de masse et la lecture des messages
entrants propres à chaque fournisseur appartiennent à l'application ou à d'autres paquets.

## État

| Partie | État |
|---|---|
| `PhilSmsBundle` et sa configuration `phil_sms` | Implémenté et testé |
| Segments comptés en GSM-7 et en UCS-2, caractères d'extension et paires de substitution jamais coupés, caractères UCS-2 nommés | Implémenté et testé |
| Envoi par le texter : un numéro d'un plan, mobile sauf avis contraire, consentement, segments permis | Implémenté et testé |
| STOP, START et HELP lus à la réception, en anglais et en français ; consentement retiré aussitôt ; une réponse par mot-clé | Implémenté et testé |
| Changements de consentement gardés en preuve, dans une table par DBAL, dans le magasin de l'application, ou en mémoire hors production | Implémenté et testé |
| Rapports des fournisseurs lus par symfony/webhook : `SmsEvent::UNSUBSCRIBED`, livré, échoué, cliqué | Implémenté et testé |
| Les consentements dans les demandes d'accès et d'effacement de `phil/privacy-bundle` | Implémenté et testé |
| Une cible de fuzz pour le compteur de segments et le lecteur de mots-clés | Implémenté et testé |
| Les heures calmes dans le fuseau du destinataire ; un gabarit des réponses | Pas écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis et l'installation. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Envoyer et recevoir](doc/fr/sending-and-receiving.md) | Les segments, les vérifications avant l'envoi, les mots-clés, le consentement et les rapports des fournisseurs. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les événements à écouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du bundle et sa cible de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\SmsBundle\PhilSmsBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_sms.yaml
phil_sms:
    from: '+15145550100'
    replies:
        stop: 'You will receive no more texts. Reply START to resume.'
    remote_event_consumers: [twilio]
```

```php
use Phil\Phone\PhoneNumber;
use Phil\SmsBundle\Application\SmsSender;

$sender->preview('Coût : 5 €')->ucs2Triggers; // ['û']: one character moves the text to UCS-2
$sender->send(PhoneNumber::parse('+33 6 12 34 56 78'), 'Table {table} is ready.', ['{table}' => 12]);
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-mbstring`, et Symfony 8.2 ou une version plus récente avec un transport
texter de `symfony/notifier`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
