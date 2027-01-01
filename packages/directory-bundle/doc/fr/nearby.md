<!-- phil-dev source-sha256=bd0b162327cd218e8eff4bef5b49388f5d7fe5d3e8aa167c455ae9e92d0ce4d6 -->
<!-- phil-dev source-sha256=0 -->
# Les fiches par distance

Avec `nearby: true`, un genre a une page de ses fiches qui ont une position, `podcasts/nearby`, liée depuis sa liste.

```yaml
phil_directory:
    genres:
        shop: { path: shops, title: Shops, nearby: true }
```

## Autour de la personne

Un bouton, « Autour de moi », demande au navigateur où se trouve la personne, quand elle appuie et jamais avant. Le
navigateur trie alors les fiches, cache celles qui dépassent la distance choisie et écrit chaque distance. **La position
ne quitte jamais le navigateur** : la page contient déjà chaque fiche avec sa position, et rien n'est envoyé au serveur.

Le travail est celui du contrôleur `distance-sort` de `phil/geo-bundle` ; le contrôleur `nearby` de ce bundle lui donne
la distance choisie et dit ce qui a été trouvé dans une région active, pour les lecteurs d'écran. Les deux sont déclarés
dans un `assets/package.json`. Une application qui a `symfony/stimulus-bundle` les active :

```json
{
    "controllers": {
        "@phil/geo-bundle": { "distance-sort": { "enabled": true, "fetch": "eager" } },
        "@phil/directory-bundle": { "nearby": { "enabled": true, "fetch": "eager" } }
    }
}
```

Sans le script, le bouton ne paraît pas et la page est la liste entière.

Un site dont l'en-tête `Permissions-Policy` interdit `geolocation` la permet sur ses propres pages : `geolocation=(self)`.

## Depuis une ville

Quand l'application a un géocodeur ([`phil/geo-bundle`](https://github.com/parler-haut-interagir-librement/geo-bundle)),
la page demande aussi une ville. Le serveur la trouve, trie les fiches et cache celles qui sont trop loin : aucun script
n'est nécessaire. Le nom de la ville part chez le fournisseur du géocodeur, ce que la page dit. Le formulaire est envoyé
par POST et sa réponse n'est jamais conservée, pour que ni l'adresse de la page ni un cache ne garde la ville. Un
fournisseur en panne, ou une ville qu'il ne connaît pas, laisse la liste entière, avec un message au champ.

Tout le monde peut envoyer ce formulaire : une application dont le fournisseur compte les requêtes limite combien un
visiteur en envoie.

## Les bornes

La distance est de 10, 25, 50, 100 ou 250 km, à vol d'oiseau. La page contient 1000 fiches au plus, et le dit au-delà.

La position d'une fiche est publique, ici comme sur sa page : une fiche dont l'endroit exact est privé a une position
arrondie avant d'être écrite.
