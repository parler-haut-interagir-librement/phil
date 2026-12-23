# Reference

| Type | Kind | Role |
|---|---|---|
| `PhilContactFormBundle` | `final class`, `AbstractBundle` | Alias `phil_contact_form`; the services; the spam protection required |
| `Application\ContactMessage` | `final class` | What a visitor writes, with its checks |
| `Application\ConsentProof` | `final readonly class` | What proves a consent: the text, the version, the page and the instant |
| `Application\Recipients` | interface | Who receives a message |
| `Application\ConfiguredRecipients` | `final readonly class`, `Recipients` | The configuration's recipients |
| `Infrastructure\Form\ContactFormType` | form type | The form, protected |
| `Infrastructure\Form\ConsentRequest` | `final readonly class` | The consent the form asks for, and its proof once the box is ticked |
| `Infrastructure\Mailer\ContactMailer` | `final readonly class` | The email |
| `Infrastructure\DependencyInjection\GlobalSenderPass` | `final readonly class`, compiler pass | A sender required: the `sender` or the Mailer's global `From` header |
| `Infrastructure\Http\ContactFormController` | controller | The page |
| `config/routes.php` | routes | `phil_contact_form`, `GET` and `POST` |
| `templates/contact.html.twig`, `_form.html.twig`, `email/message.*.twig` | templates | The page, the form, the email |
