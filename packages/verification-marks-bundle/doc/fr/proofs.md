<!-- phil-dev source-sha256=099c100f80633ea2ccfdb571d6de9367e557ac9e3c99b40d795f9bd82115e77e -->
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

## Le domaine de ce site

Un autre site de marques de vérification prouve le domaine de ce site de la même façon : il donne une valeur, que ce
site sert. Avec phil/well-known-bundle inscrit et `well_known` activé, le fichier `/.well-known/<name>.txt` tient une
ligne `<name>=<jeton>` par jeton de la configuration — ceux de l'hôte demandé sous `well_known.hosts`, sinon ceux de
`well_known.tokens` — et répond 404 quand il n'y en a aucun. Le fichier ne sert que la configuration : un membre qui
prouve un domaine ici publie la valeur sur ce domaine, jamais par ce fichier, si bien qu'aucun membre ne peut prouver le
domaine de ce site en lançant un défi.

```yaml
phil_verification_marks:
    well_known:
        enabled: true
        tokens: ['0123456789abcdef0123456789abcdef']
```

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

Un tour retire d'abord les défis de domaine dont l'expiration est passée, puis prend les liens et les domaines dont la
dernière vérification est plus vieille que `recheck.after`, les plus anciens d'abord, au plus `recheck.batch`, et lit
chacun de nouveau. Une preuve toujours là garde sa marque et sa vérification est datée ; une preuve disparue révoque la
marque avec la raison de la bibliothèque, et `MarkRevoked` part.

Une preuve illisible ne change rien tant que `recheck.grace` n'est pas passée au-delà de la période : un site tombé une
nuit garde sa marque, un site disparu depuis des semaines la perd. La commande affiche le tour :

```text
100 marks checked: 97 confirmed, 1 revoked, 2 unreachable; 3 expired domain challenges removed.
```

Une marque toujours illisible reste due, et le tour suivant la lit en premier : un tour avec beaucoup de sites
illisibles en vérifie moins d'autres, ce que compense un lot plus grand ou une période plus courte.
