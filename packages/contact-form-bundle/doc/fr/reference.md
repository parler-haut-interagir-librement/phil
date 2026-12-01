<!-- phil-dev source-sha256=cf78f829b1fa1a7a67f33c9e49e50ae64f149363fcf5d51bfa1e4f94161afdae -->
# Référence

| Type | Sorte | Rôle |
|---|---|---|
| `PhilContactFormBundle` | `final class`, `AbstractBundle` | Alias `phil_contact_form` ; les services ; la protection contre le pourriel requise |
| `Application\ContactMessage` | `final class` | Ce qu'écrit un visiteur, avec ses vérifications |
| `Application\Recipients` | interface | Ceux qui reçoivent un message |
| `Application\ConfiguredRecipients` | `final readonly class`, `Recipients` | Les destinataires de la configuration |
| `Infrastructure\Form\ContactFormType` | type de formulaire | Le formulaire, protégé |
| `Infrastructure\Mailer\ContactMailer` | `final readonly class` | Le courriel |
| `Infrastructure\DependencyInjection\GlobalSenderPass` | `final readonly class`, passe de compilation | Un expéditeur requis : le `sender` ou l'en-tête `From` global du Mailer |
| `Infrastructure\Http\ContactFormController` | contrôleur | La page |
| `config/routes.php` | routes | `phil_contact_form`, `GET` et `POST` |
| `templates/contact.html.twig`, `_form.html.twig`, `email/message.*.twig` | gabarits | La page, le formulaire, le courriel |
