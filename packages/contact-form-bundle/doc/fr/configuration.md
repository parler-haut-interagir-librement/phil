<!-- phil-dev source-sha256=5fa2030e06ce315074e68726c2662ec4bf182f73d3152cf4467bbbdf74f4b150 -->
# Configuration

```yaml
phil_contact_form:
    sender: contact@example.com          # null by default: the Mailer's global From header
    recipients: [info@example.com]       # required: at least one
    subject_prefix: '[Contact] '         # '' by default
    template: '@PhilContactForm/contact.html.twig'
    consent:
        text: contact.offers              # null by default: the form asks for no consent
        version: '2026-12'                # '1' by default
```

| Clé | Signification |
|---|---|
| `sender` | Le `From` de chaque message : une adresse depuis laquelle le domaine du site peut envoyer, sinon SPF et DMARC échouent ; sans elle, l'en-tête `From` global du Mailer |
| `recipients` | Ceux qui reçoivent les messages, par `ConfiguredRecipients` |
| `subject_prefix` | Le début de chaque sujet, pour trier les messages |
| `template` | Le gabarit de la page, qui reçoit `form`, `sent` et `failed` |
| `consent.text` | Le texte à côté de la case, ou sa clé dans les traductions `messages` de l'application ; sans lui, aucune case. Voir [Demander un consentement](page.md#demander-un-consentement) |
| `consent.version` | La version du formulaire gardée avec le consentement : changez-la avec le texte ou la page |

| Service | Rôle |
|---|---|
| `ConfiguredRecipients`, avec l'alias `Recipients` | Les destinataires de la configuration |
| `ContactFormType` | Le formulaire, avec l'étiquette `form.type` |
| `ConsentRequest` | Le consentement que demande le formulaire, avec `consent.text` |
| `ContactMailer` | Le courriel |
| `ContactFormController` | La page, public, avec l'étiquette `controller.service_arguments` |
| `GlobalSenderPass` | Fait échouer la construction du conteneur sans `sender` ni en-tête `From` global |

## Un seul expéditeur pour le site

Le site nomme son expéditeur une fois, comme un en-tête que le Mailer ajoute à chaque courriel qui n'a pas de `From` à
lui :

```yaml
# config/packages/mailer.yaml
framework:
    mailer:
        headers:
            From: 'Example <contact@example.com>'
```

Sans `sender`, les messages du formulaire prennent cet en-tête, que l'application nomme un seul `dsn` ou plusieurs
`transports`. Un `sender` du bundle passe en premier. Sans l'un ni l'autre, le conteneur ne se construit pas :
`phil_contact_form.sender is not set and the Mailer adds no "From" header …`.
