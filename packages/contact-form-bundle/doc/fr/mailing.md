<!-- phil-dev source-sha256=826df639fce6e0c059cadeae00a05646af91a38ee48b6aaa425570ac13cb7e9d -->
# Envoi du courriel

`ContactMailer` envoie un `TemplatedEmail` :

| Partie | Contenu | Pourquoi |
|---|---|---|
| `From` | Le `sender`, sinon l'en-tête `From` global du Mailer | L'adresse d'un visiteur dans `From` échoue aux vérifications SPF et DMARC du domaine, et le message aboutit dans les pourriels |
| `To` | Les `Recipients` du message | |
| `Reply-To` | Le visiteur, avec son nom | Répondre, c'est lui répondre |
| `Subject` | Le `subject_prefix`, puis le sujet ou le nom du visiteur | |
| `X-Auto-Response-Suppress` | `OOF, AutoReply` | Les réponses d'absence ne sont pas envoyées au formulaire |

Les sauts de ligne du nom et du sujet sont remplacés par des espaces : ce qu'un robot soumet n'ajoute aucun en-tête. Le
corps est `@PhilContactForm/email/message.html.twig` et `message.txt.twig`, qui reçoivent `contact`, dans la langue de
la requête.

Rien n'est envoyé au visiteur : une copie permettrait à n'importe qui d'envoyer un texte de son choix à n'importe quelle
adresse par l'intermédiaire du site.

## Envoyer par Messenger

`ContactMailer` envoie par les transports de Symfony Mailer (`mailer.transports`), jamais par `MailerInterface` : le
courriel est produit et envoyé durant la requête, et le refus d'un transport est connu aussitôt, ce à quoi la page
répond par un `503` avec le formulaire encore rempli. Une application qui dirige `SendEmailMessage` vers un transport
Messenger asynchrone ne met quand même rien d'un message en file d'attente : par `MailerInterface`, le message mis en
file contiendrait le courriel non produit, avec le nom, l'adresse et le message du visiteur dans son contexte, gardé par
le transport et par son transport d'échecs jusqu'à ce que quelqu'un le relance ou le retire.

Ce qui reste à l'application : la configuration propre du service d'envoi — DSN, `X-Transport`, `envelope`, `headers` —,
que les transports appliquent comme à n'importe quel courriel, et les courriels qu'elle envoie elle-même. Un contrôleur
de l'application qui appelle `ContactMailer::send()` attrape `TransportExceptionInterface`, comme le fait la page du
bundle, et la `RateLimitExceededException` de symfony/rate-limiter, que lève avant tout envoi un transport de Mailer
auquel on a donné un `rate_limiter`, une fois sa limite dépassée. Ce limiteur est le plafond du compte chez le
fournisseur, partagé par tous les paquets qui envoient par le transport ; la page y répond par `503` et un
`Retry-After`.
