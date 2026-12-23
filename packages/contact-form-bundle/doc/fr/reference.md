<!-- phil-dev source-sha256=444db0addceb3feae18c6022bf8b039e146cbc2dc6e113437637451278f24038 -->
# Référence

| Type | Sorte | Rôle |
|---|---|---|
| `PhilContactFormBundle` | `final class`, `AbstractBundle` | Alias `phil_contact_form` ; les services ; la protection contre le pourriel requise |
| `Application\ContactMessage` | `final class` | Ce qu'écrit un visiteur, avec ses vérifications |
| `Application\ConsentProof` | `final readonly class` | Ce qui prouve un consentement : le texte, la version, la page et l'instant |
| `Application\Recipients` | interface | Ceux qui reçoivent un message |
| `Application\ConfiguredRecipients` | `final readonly class`, `Recipients` | Les destinataires de la configuration |
| `Infrastructure\Form\ContactFormType` | type de formulaire | Le formulaire, protégé |
| `Infrastructure\Form\ConsentRequest` | `final readonly class` | Le consentement que demande le formulaire, et sa preuve une fois la case cochée |
| `Infrastructure\Mailer\ContactMailer` | `final readonly class` | Le courriel |
| `Infrastructure\DependencyInjection\GlobalSenderPass` | `final readonly class`, passe de compilation | Un expéditeur requis : le `sender` ou l'en-tête `From` global du Mailer |
| `Infrastructure\Http\ContactFormController` | contrôleur | La page |
| `config/routes.php` | routes | `phil_contact_form`, `GET` et `POST` |
| `templates/contact.html.twig`, `_form.html.twig`, `email/message.*.twig` | gabarits | La page, le formulaire, le courriel |
