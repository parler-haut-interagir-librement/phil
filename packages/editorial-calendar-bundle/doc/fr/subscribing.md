<!-- phil-dev source-sha256=53d6b48a20c3d3a821a4b8f64272deaaeb152ffb8178f83427397492cfe630a0 -->
# S'abonner

Avec `feed.domain`, chaque compte qui voit le calendrier peut demander une adresse à lui, pour montrer les publications
dans une application de calendrier, d'un mois en arrière à un an en avant.

- L'adresse contient un secret de 32 octets aléatoires. Elle est montrée une fois ; la table n'en garde que l'empreinte
  SHA-256.
- Une nouvelle adresse révoque la précédente. Une adresse peut aussi être révoquée sans en créer une autre.
- À chaque lecture, le bundle charge de nouveau le compte et demande s'il peut encore voir le calendrier. Un compte
  supprimé, désactivé ou sans ce droit reçoit un 404.

Cette dernière vérification demande le fournisseur d'utilisateurs de l'application. Avec plusieurs fournisseurs, Symfony
n'en nomme aucun pour toute l'application : personne ne peut alors s'abonner tant que vous n'écrivez pas un
[`CalendarAccess`](extension-points.md) dont `mayFollow()` répond.

Elle demande aussi le vérificateur de comptes, qui connaît les comptes désactivés. Quand un pare-feu nomme son propre
`user_checker`, Symfony n'en nomme aucun pour toute l'application, et personne ne peut s'abonner tant qu'un alias ne dit
pas lequel consulter :

```yaml
# config/services.yaml
services:
    Symfony\Component\Security\Core\User\UserCheckerInterface: '@App\Security\UserChecker'
```

## Ce que dit le flux

Un événement pour chaque élément seul et chaque lot, avec son titre, sa langue, son état et la référence de son contenu,
`editorial_idea:` et son propre identifiant tant que celui-ci n'existe pas ; jamais son auteur ou son autrice. Au-delà
de 2 000 éléments seuls ou de 2 000 lots, les plus éloignés sont laissés de côté. Un élément retiré, supprimé ou sans
date n'est plus dans le flux. Le moment où il disparaît d'une application de calendrier dépend de celle-ci, qui peut en
garder une copie : n'écrivez pas dans un titre ce qui doit rester secret.

Le serveur web écrit les adresses auxquelles il répond dans son journal d'accès, et celle-ci est une clé : laissez le
chemin du flux hors de ce journal, ou masquez-le.

Le flux porte une étiquette d'entité, pour qu'une application de calendrier qui redemande reçoive une réponse courte
quand rien n'a changé.
