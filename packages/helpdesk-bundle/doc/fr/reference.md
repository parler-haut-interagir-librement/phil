<!-- phil-dev source-sha256=02956b5cd5134c003aa9fc3db2fc9e8c3251aa496b1dfeeb05a3924a73d6167a -->
# Référence

## Bundle

| Classe ou fichier | Rôle |
|---|---|
| `PhilHelpdeskBundle` | Le bundle : sa configuration `phil_helpdesk`, le type de notification déclaré à phil/notifications-bundle, le jeton CSRF sans état |
| `config/routes.php` | Les routes des pages des demandeurs |
| `config/routes_agents.php` | Les routes du bureau des agents |
| `recipe/0.1` | La recette Flex : le bundle, une file et les routes |

## Domaine

| Classe | Rôle |
|---|---|
| `Domain\Model\Ticket` | Une demande : sa conversation, sa file, son statut, son demandeur, son responsable et ses instants |
| `Domain\ValueObject\QueueName` | Le nom d'une file |
| `Domain\ValueObject\MessageId` | L'identifiant d'un courriel, tiré de ses en-têtes |
| `Domain\ValueObject\NotedMail` | Un courriel noté pour une demande, et quand |
| `Domain\Ticket\Status` | `New`, `Open`, `Waiting`, `Resolved` ou `Closed` |
| `Domain\Repository\TicketRepository` | Le dépôt des demandes |
| `Domain\Repository\MailThreadRepository` | Le dépôt de la demande à laquelle appartient chaque courriel |
| `Domain\Exception\HelpdeskException` | Ce qu'est chaque échec du service d'assistance |
| `Domain\Exception\InvalidQueue` | Une file mal formée ou non déclarée |
| `Domain\Exception\TicketNotFound` | Une demande qui n'existe pas ou qui n'est pas pour la personne qui la demande |
| `Domain\Exception\TransitionRefused` | Un changement de statut que le workflow n'autorise pas |
| `Domain\Exception\CannedReplyNotFound` | Une réponse type non proposée pour la demande |
| `Domain\Exception\CannedReplyChanged` | Une réponse type dont le texte n'est plus celui que l'agent a lu |

## Application

| Classe | Rôle |
|---|---|
| `Application\Helpdesk` | Le point d'entrée : ouvrir, adopter, répondre, retirer, le bureau, répondre en tant qu'agent, réponses types, assigner, déplacer, libérer un agent, transitions, suivre un message, les courriels d'une demande |
| `Application\TicketWorkflow` | La machine à états `phil_helpdesk_ticket` et son magasin de marquage |
| `Application\Queues`, `Queue` | Les files de la configuration |
| `Application\CannedReply` | Une réponse type proposée : son identifiant et son libellé |
| `Application\CannedReplyPreview` | Une réponse type telle qu'elle est écrite pour une demande, et l'empreinte de son texte |
| `Application\NoCannedReplies` | Aucune réponse type |
| `Application\Contract\QueueAccess` | Si la personne connectée travaille une file |
| `Application\Contract\CannedReplies` | Les réponses types d'une demande, et leur texte |
| `Application\Event\TicketOpened`, `TicketAssigned` | Les événements, par identifiants |

## Infrastructure

| Classe | Rôle |
|---|---|
| `Infrastructure\Conversation\ClosedRequestGuard` | Ferme la conversation d'une demande fermée |
| `Infrastructure\Conversation\FollowMessages` | Fait suivre au service d'assistance les messages écrits ailleurs |
| `Infrastructure\Doctrine\HelpdeskTables` | Les tables, ajoutées à un `Schema` |
| `Infrastructure\Doctrine\DbalTicketRepository` | Le dépôt DBAL des demandes |
| `Infrastructure\Doctrine\DbalMailThreadRepository` | Le dépôt DBAL des courriels |
| `Infrastructure\Doctrine\SchemaListener` | Ajoute les tables au schéma que génère l'ORM |
| `Infrastructure\Security\RoleQueueAccess` | Les agents d'une file par rôle |
| `Infrastructure\Twig\TwigCannedReplies` | Les réponses types de la configuration |
| `Infrastructure\Twig\HelpdeskExtension` | `phil_helpdesk_kit()`, `phil_helpdesk_name()` et `phil_helpdesk_link()` |
| `Infrastructure\Twig\KitComponents` | Les noms des recettes du kit |
| `Infrastructure\Http\RequesterController` | Les pages des demandeurs |
| `Infrastructure\Http\AgentController` | Le bureau des agents, aussi greffé sur EasyAdmin |
| `Infrastructure\Http\PageQuery` | La page d'une liste, lue dans la chaîne de requête par `#[MapQueryString]` dans ses bornes |
| `Infrastructure\Http\HelpdeskRequest` | La vérification CSRF sans état des formulaires |
| `Infrastructure\Http\TicketLinks` | Le lien absolu vers une demande pour la personne à qui va un courriel |
| `Infrastructure\EasyAdmin\HelpdeskAdmin` | Le lien du menu d'un tableau de bord, et les routes et la mise en page dans une interface d'administration |
| `Infrastructure\Notifications\NotifyAssignee` | Avertit un agent d'une demande qui lui est assignée |
| `Infrastructure\Privacy\HelpdeskPrivacy` | L'exportation et l'effacement. L'exportation nomme le rôle de la personne dans chaque demande : `requester`, `assignee`, `agent`, ou `participant` quand elle n'en est plus l'agent ou y a seulement pris part |
| `Infrastructure\DependencyInjection\HelpdeskServices` | Les services de la configuration |
| `Infrastructure\DependencyInjection\KitSubdirectoryPass` | Lit le sous-répertoire des composants du Toolkit |

## Gabarits et traductions

| Fichier | Rôle |
|---|---|
| `templates/layout.html.twig` | La mise en page par défaut, avec les blocs `title` et `main` |
| `templates/easyadmin/layout.html.twig` | La mise en page dans une interface d'administration EasyAdmin |
| `templates/requests.html.twig`, `new.html.twig`, `request.html.twig` | Les pages des demandeurs |
| `templates/desk.html.twig`, `ticket.html.twig` | Le bureau des agents |
| `templates/_status.html.twig` | Le statut d'une demande, la recette `Badge` |
| `translations/phil_helpdesk.en.php`, `phil_helpdesk.fr.php` | Les libellés |
| `translations/phil_notifications.en.php`, `phil_notifications.fr.php` | Les textes de la notification |
