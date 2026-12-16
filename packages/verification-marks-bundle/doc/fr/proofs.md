<!-- phil-dev source-sha256=463b4d8d760869529dd953eff047c25d333e870ee476a9b1f45dccd292aaf531 -->
# Preuves

## Un lien

Un membre donne l'adresse d'une page de son site. Le bundle la lit par phil/safe-http, en HTML, et la bibliothèque y
cherche un lien vers l'adresse du profil du membre avec `rel="me"`, comme Mastodon confirme un lien. Trouvé, la marque
dit que le site est celui du membre ; absent, le formulaire le dit et rien n'est gardé.

## Un domaine

Un membre demande à prouver un domaine et reçoit une valeur, `verification-mark=…`, qui attend sept jours. Il la publie
dans un enregistrement TXT de `_verification-mark.<domain>`, ou dans le fichier
`https://<domain>/.well-known/verification-mark.txt`, puis demande au bundle de vérifier. Les enregistrements sont lus
d'abord ; le fichier seulement quand aucun enregistrement ne tient la valeur. Une valeur trouvée dans l'un ou l'autre
prouve le domaine, et le défi prend fin.

## Ce qui empêche une lecture

Une lecture qui échoue n'est pas une preuve absente : la page dit que le site ou le domaine n'a pas pu être lu, et rien
ne change.

| Lecture | Prise pour |
|---|---|
| Une adresse que refuse phil/safe-http : privée, de bouclage, réservée, autre que HTTP | Illisible |
| Un hôte qui ne répond pas à temps, ou trop de redirections | Illisible |
| Une recherche TXT qui échoue | Illisible |
| Une réponse autre que 2xx, ou une page qui n'est pas du HTML | Aucune preuve : lue, et vide |
| Une page plus longue que `http.max_bytes` | Lue jusqu'à la limite |
| Un domaine dont les enregistrements et le fichier ont été lus et ne tiennent pas la valeur | Aucune preuve |

Un domaine dont les enregistrements n'ont pas pu être lus, et dont le fichier ne tient pas la valeur, est illisible
plutôt que non prouvé : la valeur est peut-être dans les enregistrements.

## Les revérifications

Un tour prend les liens et les domaines dont la dernière vérification est plus vieille que `recheck.after`, les plus
anciens d'abord, au plus `recheck.batch`, et lit chacun de nouveau. Une preuve toujours là garde sa marque et sa
vérification est datée ; une preuve disparue révoque la marque avec la raison de la bibliothèque, et `MarkRevoked` part.

Une preuve illisible ne change rien tant que `recheck.grace` n'est pas passée au-delà de la période : un site tombé une
nuit garde sa marque, un site disparu depuis des semaines la perd. La commande affiche le tour :

```text
100 marks checked: 97 confirmed, 1 revoked, 2 unreachable.
```

Une marque toujours illisible reste due, et le tour suivant la lit en premier : un tour avec beaucoup de sites illisibles
en vérifie moins d'autres, ce que compense un lot plus grand ou une période plus courte.
