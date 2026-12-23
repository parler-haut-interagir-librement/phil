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

| Key | Means |
|---|---|
| `sender` | The `From` of every message: an address the site's domain may send from, or SPF and DMARC fail; without it, the Mailer's global `From` header |
| `recipients` | Who receives the messages, through `ConfiguredRecipients` |
| `subject_prefix` | What every subject starts with, to sort the messages |
| `template` | The template of the page, given `form`, `sent` and `failed` |
| `consent.text` | The text beside the box, or its key in the `messages` translations of the application; without it, no box. See [Asking for a consent](page.md#asking-for-a-consent) |
| `consent.version` | The version of the form kept with the consent: change it with the text or the page |

| Service | Role |
|---|---|
| `ConfiguredRecipients`, aliased `Recipients` | The recipients of the configuration |
| `ContactFormType` | The form, tagged `form.type` |
| `ConsentRequest` | The consent the form asks for, with `consent.text` |
| `ContactMailer` | The email |
| `ContactFormController` | The page, public, tagged `controller.service_arguments` |
| `GlobalSenderPass` | Fails the build when there is neither a `sender` nor a global `From` header |

## One sender for the site

The site names its sender once, as a header the Mailer adds to every email that has no `From` of its own:

```yaml
# config/packages/mailer.yaml
framework:
    mailer:
        headers:
            From: 'Example <contact@example.com>'
```

Without `sender`, the messages of the form take that header, whether the application names one `dsn` or several
`transports`. A `sender` of the bundle comes first. With neither, the container does not build:
`phil_contact_form.sender is not set and the Mailer adds no "From" header …`.
