<!-- phil-dev source-sha256=921f7440caecd8ea4864f4148a2a1bc843f5d06abde73c44658a13ccefcf17dc -->
# Crochets

## La soumission d'un contenu

Un paquet appelle `Submissions::submit($target, $author, $text)` quand un membre crée un contenu — une question, un
message de forum, une annonce, un commentaire —, avant de le publier :

```php
$submission = $submissions->submit(TargetReference::of('forum.post', $post->id), $author, $post->body);

match ($submission->verdict) {
    ScreeningVerdict::Block => throw new PostRefused(),
    ScreeningVerdict::Hold => $post->holdForModeration(),
    ScreeningVerdict::Allow, ScreeningVerdict::Flag => $post->publish($submission->text),
};
```

| Verdict | Ce qui s'est passé | Le paquet |
|---|---|---|
| `Allow` | Rien à noter | Publie |
| `Flag` | Un mot surveillé a demandé de signaler : un signalement attend, le contenu est publié | Publie |
| `Hold` | Un mot surveillé a demandé de retenir, ou le bac à sable du premier message l'a retenu : un signalement attend | Le garde non publié jusqu'à `Approve` |
| `Block` | Un mot surveillé l'a refusé ; rien n'atteint la file | Le refuse |

`text` est le texte à conserver, un mot remplacé ou censuré par les mots surveillés ; `null` quand aucun texte n'a été
donné.

## Le bac à sable du premier message

Pour les types de cibles de `sandbox.types`, le premier contenu d'un membre attend dans la file (source `sandbox`,
raison `first-post`). **Approuver un premier message retenu sort son auteur du bac à sable** ; son contenu suivant est
publié sur-le-champ. Le retirer le laisse dans le bac à sable. La politique est un port, `SandboxPolicy` : une
application qui retient selon une autre règle — un nombre de messages approuvés, l'ancienneté du compte — le remplace.

## Les mots surveillés

`WordScreen` lit un texte et répond par un `Screening` : un verdict, le texte à conserver et les mots qui ont
correspondu, que le signalement garde comme commentaire. La valeur par défaut, `NoWordScreen`, laisse tout passer ;
`phil/watched-words` apporte l'adaptateur qui bloque, censure, retient, signale, remplace, relie et étiquette.

## Le masquage temporaire par des membres de confiance

`TemporaryHides::hide($target, $comment)` permet à un membre d'un niveau de confiance élevé de masquer un contenu
sur-le-champ : le paquet de la cible le masque, et un signalement attend (source `trusted_hide`, raison
`hidden-by-member`), où un modérateur le rétablit ou le confirme. Qui est de confiance est un port, `TrustedHiders` ; la
valeur par défaut ne fait confiance à personne, et `phil/trust-levels-bundle` apporte l'adaptateur. `mayHide()` dit
si le membre courant le peut.

## Le masquage pour examen après des signalements

Avec `review_hold.reports`, le signalement d'un membre qui porte à ce nombre les signalements ouverts de membres
distincts masque le contenu jusqu'à l'examen de la modération : un signalement du bundle rejoint la file (source
`review_threshold`), avec la raison que la plupart des signalements ont donnée — à égalité, la première donnée —, puis le
paquet de la cible masque le contenu, et l'ajournement de la cible, s'il y en a un, prend fin. Les signalements des mots
surveillés, du bac à sable et des membres de confiance ne comptent pas, et un contenu déjà masqué pour examen ou par un
membre de confiance n'est pas masqué de nouveau. Chaque décision ferme les signalements, donc le compte repart après
elle : un modérateur rétablit le contenu, ou confirme le masquage.

L'auteur lit pourquoi, et personne d'autre : `phil_moderation_review_hold(type, id)` donne la raison et le moment à
l'auteur du contenu, `null` à tout autre, jamais qui a signalé ni combien. Le gabarit
`@PhilModeration/_review_hold.html.twig` l'affiche :

```twig
{{ include('@PhilModeration/_review_hold.html.twig', {type: 'forum.post', id: post.id}) }}
```

Désactivé par défaut : un nombre de signalements de membres est un signal qu'un groupe peut atteindre exprès, ce qu'un
site pèse avant de le régler.

## Les profils

Quand l'application fournit un service `MemberProfiles`, les profils deviennent une cible de type `profile`, dont
l'identifiant est celui du membre : un profil est signalé, retenu et jugé comme n'importe quel contenu. `Hide` masque le
profil public ou réinitialise son nom affiché, son avatar et sa description, `Restore` le montre de nouveau, `Remove`
les vide — comme l'application les implémente.
