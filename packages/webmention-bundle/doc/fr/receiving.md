<!-- phil-dev source-sha256=2eee08f8f532df6f48add47c082a8efa09dd2c04b9661bfcf35a49fa11673f68 -->
# Réception

## Le point de réception

Le point de réception prend `source` et `target`, encodés en formulaire, dans un corps de 8 Kio au plus, lu avant tout
le reste. Il répond en texte brut :

| Statut | Quand |
|---|---|
| `202` | La mention est gardée, due pour vérification ; la même paire renvoyée est rendue due de nouveau |
| `400` | Un paramètre manque, une adresse n'est pas une adresse `http` ou `https` publique, les deux sont la même page, ou la cible n'est pas une page de `hosts` |
| `413` | Le corps dépasse 8 Kio |
| `415` | Le corps n'est pas `application/x-www-form-urlencoded` |
| `429` | `max_due` mentions attendent déjà leur vérification ; `Retry-After: 3600` |

La source doit être une adresse publique : pas d'adresse IP, pas de `localhost`, pas de nom d'utilisateur. La cible
peut être une adresse `localhost`, pour un site en développement, quand `hosts` nomme `localhost`. Deux adresses qui ne
diffèrent que par leur fragment sont la même page. `Receiver::receive()` fait les mêmes vérifications pour une
application qui reçoit autrement.

## La vérification

`phil:webmention:verify`, ou `Verifier::verifyDue()`, lit la source de chaque mention due, la plus ancienne d'abord, par
`phil/safe-http` : l'adresse et chaque redirection sont publiques, le temps, les octets (`max_bytes`) et les
redirections sont bornés, et seuls le HTML, le XHTML et le texte brut sont lus. Ensuite :

| La source répond | La mention devient |
|---|---|
| `410` | Disparue |
| Un autre statut que `2xx`, rien, ou une page trop coûteuse à lire | Rejetée si elle n'a jamais été vérifiée ; gardée telle quelle sinon, pour qu'un site en panne une heure n'efface pas ce qu'il disait |
| `2xx`, sans lien vers la cible | Rejetée, ou disparue quand elle a déjà été vérifiée |
| `2xx`, avec un lien vers la cible | Approuvée ou retenue, selon la politique d'approbation, sauf si un modérateur a déjà décidé |

Une mention qu'un modérateur a refusée reste refusée, quoi que réponde sa source. Une décision ou un effacement fait
pendant la lecture de la source tient.

Une page HTML lie la cible quand un élément `a` ou `area` la nomme par `href`, ou un élément `img`, `video`, `audio`,
`source` ou `iframe` par `src`, une fois résolu par rapport à l'adresse qui a répondu ; les fragments sont laissés hors
de la comparaison. Une page de texte brut la lie quand elle contient son adresse telle qu'écrite. Une page plus longue
que `max_bytes` n'est lue que jusque-là.

Quelques Kio de HTML peuvent demander des centaines de Mio une fois analysés. `HtmlGuard` de `phil/safe-http` le dit
avant l'analyse, et une telle page est trop coûteuse à lire, quel que soit `max_bytes`.

Chaque vérification est écrite dans le magasin avant que la source soit lue. Quand l'une d'elles tue son processus, faute
de mémoire ou arrêté par le système, sa mention passe derrière les autres et, après trois d'entre elles, sa source compte
comme une source qui ne répond pas. Une mention dont la vérification a commencé il y a moins de 5 minutes est laissée au
processus qui la vérifie : deux passages peuvent se chevaucher.

## Ce qui est lu d'une source

Les faits viennent du premier `h-entry` de la page, et de lui seul :

| Fait | Lu dans |
|---|---|
| Genre | Le premier lien `u-in-reply-to`, `u-like-of`, `u-repost-of` ou `u-bookmark-of` vers la cible : réponse, mention j'aime, partage, signet ; une réponse quand l'entrée répond à une autre page ; une simple mention sinon |
| Parent | Le premier `u-in-reply-to` qui n'est ni la cible ni la page elle-même : la réponse à laquelle celle-ci répond, comme un commentaire d'un fil que Bridgy relaie |
| Auteur | Son `p-author` : le `p-name` et l'`u-url` d'un `h-card`, ou le texte et le lien de la propriété elle-même ; jamais un autre `h-card` de la page, qui peut être celui d'une autre personne |
| Extrait | Son `e-content` ou `p-content`, sinon son `p-summary`, sinon son `p-name`, en texte, 500 caractères au plus |
| Date | Son `dt-published`, son `datetime` ou son texte, quand c'est une date ISO 8601 des années 1 à 9999 ; gardée en UTC |

Chaque texte est gardé comme texte : l'UTF-8 invalide remplacé, les caractères de contrôle et de format retirés, les
blancs réduits. Le nom de l'auteur fait 100 caractères au plus, son adresse n'est gardée que si elle est publique. Sa
photo n'est pas gardée.

## Montrer et modérer

| Appel | Fait |
|---|---|
| `Mentions::shownFor($target)` | Les mentions approuvées d'une page, la plus ancienne reçue d'abord |
| `Mentions::threadsFor($target)` | Les mêmes mentions en fils : chaque `MentionThread` tient une mention et les réponses qui lui répondent |
| `Mentions::held($limit)` | Les mentions qui attendent un modérateur |
| `Mentions::decide($id, true)` / `decide($id, false)` | Approuve ou refuse une mention ; les vérifications suivantes gardent la décision |
| `Mentions::forget($id)` | Efface une mention, avec le nom et l'adresse de son auteur |

Un gabarit montre ce qu'il veut d'une `Mention` : `kind`, `author->name`, `author->url`, `content`, `published`,
`source`. Chaque texte est brut : laissez Twig l'échapper. Un lien vers la source ou l'auteur devrait porter
`rel="nofollow ugc"`.

`forget()` laisse la même source renvoyer sa mention ; un modérateur qui ne veut jamais la montrer la refuse plutôt.

## Les fils

Une réponse dont le parent est la page d'une autre mention montrée de la même cible est montrée sous elle, quel que soit
l'ordre de leur arrivée : `threadsFor()` reconstruit les fils à chaque appel, si bien qu'une réponse reçue avant son
parent le rejoint dès que le parent est montré. D'ici là, et tant que son parent est retenu, refusé ou disparu, la
réponse reste seule. Chaque mention paraît une fois, même dans un cycle de réponses, qui commence à la plus ancienne.

## La purge

Une mention rejetée ou disparue garde l'adresse, et peut-être le nom, de quelqu'un qui n'a jamais demandé à être montré
ici. `phil:webmention:purge`, ou `Retention::purge()`, efface celles dont la dernière vérification — ou la réception,
quand aucune n'a lu leur source — est plus vieille que `retention_days`, 30 par défaut, comme la Loi 25 du Québec le
demande des renseignements personnels dont la fin est accomplie. Une mention retenue, montrée ou refusée n'est jamais
purgée, ni une renvoyée et due. Lancez-la chaque jour :

```sh
bin/console phil:webmention:purge
```

## Les événements

Quand un répartiteur d'événements est inscrit, `Verifier` et `Mentions` annoncent chaque changement qui franchit une
ligne, une fois :

| Événement | Quand |
|---|---|
| `MentionHeld` | Une mention commence à attendre un modérateur |
| `MentionShown` | Une mention devient montrée : approuvée à sa vérification, ou par un modérateur |
| `MentionWithdrawn` | Une mention montrée cesse de l'être : refusée, disparue ou effacée ; l'événement la tient telle qu'elle était montrée |

## Avec phil/moderation-bundle

Quand `PhilModerationBundle` est inscrit, les mentions sont sa cible `webmention` : chaque mention retenue attend dans
sa file unique, déposée comme le bac à sable dépose le premier message d'un membre, et la file montre d'où elle vient et
son extrait. L'approuver ou la rétablir la montre ; la masquer ou la retirer la refuse, si bien que la même source qui
la renvoie reste cachée. Une mention rejetée ou disparue n'existe plus pour la file.

## Avec phil/comments-bundle

Quand `PhilCommentsBundle` est inscrit et que `comments.subjects` nomme un `CommentSubjects`, chaque réponse montrée
devient un commentaire de la ressource que ce service donne à sa page, par l'auteur `webmention:<id de la mention>` : son
extrait, puis l'adresse de sa source. Les mentions j'aime, les partages, les signets et les simples mentions restent des
mentions.

- Une réponse à une réponse déjà copiée lui répond dans le même fil ; sinon, elle ouvre un fil sur la page.
- Quand un parent arrive après ses réponses, leurs commentaires passent dans son fil : chaque réponse paraît une fois.
- Une réponse retirée voit son commentaire supprimé, même sur une page qui ne prend plus de commentaires.

La `CommentPolicy` de l'application doit laisser les auteurs `webmention` commenter ces ressources ; un refus est
journalisé en avertissement et la réponse reste une mention. `MentionAuthors::name()` donne le nom que son
`AuthorDirectory` montre pour eux. Un commentaire garde l'extrait de la réponse au moment où elle a été montrée : une
vérification plus tardive ne le modifie pas.
