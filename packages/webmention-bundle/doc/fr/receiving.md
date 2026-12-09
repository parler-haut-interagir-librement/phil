<!-- phil-dev source-sha256=ce7d6e2fbdeaf5f1c7c12e204f1c692b5ff34c1fa50dc22ff4bb9e6e962ad409 -->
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
| Un autre statut que `2xx`, ou rien | Rejetée si elle n'a jamais été vérifiée ; gardée telle quelle sinon, pour qu'un site en panne une heure n'efface pas ce qu'il disait |
| `2xx`, sans lien vers la cible | Rejetée, ou disparue quand elle a déjà été vérifiée |
| `2xx`, avec un lien vers la cible | Approuvée ou retenue, selon la politique d'approbation, sauf si un modérateur a déjà décidé |

Une page HTML lie la cible quand un élément `a` ou `area` la nomme par `href`, ou un élément `img`, `video`, `audio`,
`source` ou `iframe` par `src`, une fois résolu par rapport à l'adresse qui a répondu ; les fragments sont laissés hors
de la comparaison. Une page de texte brut la lie quand elle contient son adresse telle qu'écrite. Une page plus longue
que `max_bytes` n'est lue que jusque-là.

## Ce qui est lu d'une source

Les faits viennent du premier `h-entry` de la page, et de lui seul :

| Fait | Lu dans |
|---|---|
| Genre | Le premier lien `u-in-reply-to`, `u-like-of`, `u-repost-of` ou `u-bookmark-of` vers la cible : réponse, mention j'aime, partage, signet ; une simple mention sinon |
| Auteur | Son `p-author` : le `p-name` et l'`u-url` d'un `h-card`, ou le texte et le lien de la propriété elle-même ; jamais un autre `h-card` de la page, qui peut être celui d'une autre personne |
| Extrait | Son `e-content` ou `p-content`, sinon son `p-summary`, sinon son `p-name`, en texte, 500 caractères au plus |
| Date | Son `dt-published`, son `datetime` ou son texte, quand c'est une date ISO 8601 |

Chaque texte est gardé comme texte : l'UTF-8 invalide remplacé, les caractères de contrôle et de format retirés, les
blancs réduits. Le nom de l'auteur fait 100 caractères au plus, son adresse n'est gardée que si elle est publique. Sa
photo n'est pas gardée.

## Montrer et modérer

| Appel | Fait |
|---|---|
| `Mentions::shownFor($target)` | Les mentions approuvées d'une page, la plus ancienne reçue d'abord |
| `Mentions::held($limit)` | Les mentions qui attendent un modérateur |
| `Mentions::decide($id, true)` / `decide($id, false)` | Approuve ou refuse une mention ; les vérifications suivantes gardent la décision |
| `Mentions::forget($id)` | Efface une mention, avec le nom et l'adresse de son auteur |

Un gabarit montre ce qu'il veut d'une `Mention` : `kind`, `author->name`, `author->url`, `content`, `published`,
`source`. Chaque texte est brut : laissez Twig l'échapper. Un lien vers la source ou l'auteur devrait porter
`rel="nofollow ugc"`.

`forget()` laisse la même source renvoyer sa mention ; un modérateur qui ne veut jamais la montrer la refuse plutôt. Une
mention disparue ou rejetée reste dans la table jusqu'à ce qu'elle soit effacée : une application qui ne les garde
qu'un temps les efface selon un calendrier.
