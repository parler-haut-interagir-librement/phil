# Testing

| Area | What is covered |
|---|---|
| `ContactMailer` | Sender or none, recipients, `Reply-To`, subjects, headers safe from line breaks, templates, locale |
| `ContactFormController`, `ContactFormType`, `ContactMessage` | The page, a sent message, an incomplete one, a transport that is down, options, every check |
| `PhilContactFormBundle` | The services, the configuration and its refusals, the spam protection required |
| `GlobalSenderPass` | A sender of the bundle, the global `From` header in any case, headers it cannot read, neither |
| CSRF protection | The page without session nor cookie; the submission taken or refused by `Sec-Fetch-Site`, `Origin` and `Referer`, each trap of [The page](page.md#csrf-protection) that a request shows |

A functional suite boots a kernel with FrameworkBundle — a mailer that sends nowhere, `SendEmailMessage` routed to an
asynchronous transport in memory —, TwigBundle, the spam protection and the bundle under `/contact`:
`ContactFormBundleTest` renders the page in French, submits it as a browser would, proof of work solved, reads the email
sent, sees that nothing waits in the queue, and sees a submission without protection held. `GlobalSenderTest` sends a
message without `sender`, from the Mailer's global `From` header, through one DSN and through named transports, and
sees the kernel refuse to boot with neither. Installed on its own, where
FrameworkBundle is a development requirement, the suite is skipped.

```sh
vendor/bin/phpunit packages/contact-form-bundle/tests
```
