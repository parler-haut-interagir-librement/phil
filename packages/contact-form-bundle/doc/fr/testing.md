<!-- phil-dev source-sha256=a60fdf1f0cca08600709c2aa6422ff468f1f103a0a62514a0e7b403ac27c9c9d -->
# Tests

| Domaine | Ce qui est couvert |
|---|---|
| `ContactMailer` | L'expéditeur ou son absence, les destinataires, `Reply-To`, les sujets, les en-têtes protégés des sauts de ligne, les gabarits, la locale |
| `ContactFormController`, `ContactFormType`, `ContactMessage` | La page, un message envoyé, un message incomplet, un transport en panne, les options, chaque vérification |
| `PhilContactFormBundle` | Les services, la configuration et ses refus, la protection contre le pourriel requise |
| `GlobalSenderPass` | Un expéditeur du bundle, l'en-tête `From` global quelle que soit sa casse, des en-têtes qu'elle ne peut lire, aucun des deux |

Une suite fonctionnelle démarre un noyau avec FrameworkBundle — un service d'envoi de courriels qui n'envoie nulle part,
`SendEmailMessage` acheminé vers un transport asynchrone en mémoire —, TwigBundle, la protection contre le pourriel et
le bundle sous `/contact` : `ContactFormBundleTest` produit le rendu de la page en français, la soumet comme le ferait
un navigateur, preuve de travail résolue, lit le courriel envoyé, constate que rien n'attend dans la file d'attente et
qu'une soumission sans protection est retenue. `GlobalSenderTest` envoie un message sans `sender`, depuis l'en-tête
`From` global du Mailer, par un seul DSN et par des transports nommés, et constate que le noyau refuse de démarrer sans
l'un ni l'autre. Lorsque le bundle est installé seul, où FrameworkBundle est un
prérequis de développement, la suite est ignorée.

```sh
vendor/bin/phpunit packages/contact-form-bundle/tests
```
