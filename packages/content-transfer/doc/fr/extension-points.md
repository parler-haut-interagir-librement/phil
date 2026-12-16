<!-- phil-dev source-sha256=9459beefa16cc75150c8ec7a7b19429057649adeb9e68f43afa13c9331a99999 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Donner les enregistrements du site source | Implémentez `Contract\SourceSiteInterface` et passez-la à `Exporter`. |
| Bâtir les enregistrements du site cible | Implémentez `Contract\TargetSiteInterface` et passez-la à `Planner` et `Importer`. |
| Retenir ce que le site cible a reçu | Implémentez `Contract\IdentityMapInterface` et passez-la à `Planner` et `Importer`. |
| Choisir ce qui vient avec | Passez des `Rules` à `Planner::plan()` : une stratégie par type, par élément, par défaut ; garder ce qui a déjà été reçu. |
| Borner un export | Passez la profondeur, de 0 à 10, la limite d'éléments, de 1 à 10 000, et le budget d'octets des fichiers médias en base 64, 64 Mio au plus, à `Exporter::export()`. |
| Borner ce qui est lu | Passez le plus gros document, en octets, à `PackageJson::decode()`. |
| Transférer entre des sites en développement | Construisez `Origin`, ou appelez `PackageJson::decode()`, avec `allowLocalhost: true`. |
| Figer le temps | Passez une horloge PSR-20 à `Exporter`. |

## Implémenter le site source

- `load()` donne l'élément d'un type et d'un identifiant, ou null quand le site n'en a aucun que le membre qui exporte
  peut lire : la bibliothèque exporte tout ce qu'on lui donne. L'identifiant est celui du site, propre et stable, un
  UUID ou une clé primaire, jamais un slug qui peut changer.
- Les champs d'un élément contiennent ce dont le site cible a besoin pour rebâtir l'enregistrement, en valeurs
  simples : le texte, les dates en ISO 8601, les slugs. Ses références nomment chaque élément vers lequel il pointe —
  médias, auteur, termes, pages liées —, pour que l'export les suive et que le site cible les relie. Son adresse est
  son adresse publique sur le site source.
- Un élément média porte un `MediaFile`, construit par `MediaFile::of()` à partir de ses octets ; `bytesOf()` redonne
  ces octets quand l'export les demande, sans lire au-delà de la borne reçue, la taille que le fichier déclare : lisez
  un flux par `stream_get_contents($stream, $maxBytes)`, jamais un fichier entier. Des octets tronqués sont refusés par
  leur SHA-256, et plus d'octets que demandé arrêtent l'export.

## Implémenter le site cible

- `exists()` dit si un enregistrement existe encore : celui qui a été supprimé depuis le dernier transfert est créé de
  nouveau.
- `find()` donne l'enregistrement du site cible qui correspond à un élément à rattacher, par la clé que l'application
  choisit : le pseudonyme d'un auteur, le slug d'un terme, le SHA-256 d'un fichier média. Null quand il n'y en a pas.
- `create()` bâtit l'enregistrement à partir d'un `Incoming` — l'élément, ses champs aux liens réécrits,
  l'identifiant sur le site cible de chaque élément vers lequel il pointe, les octets de son fichier média — et donne
  son identifiant. Une référence pas encore créée vaut null : `update()` suit une fois chaque élément créé.
- `update()` réécrit l'enregistrement à partir d'un `Incoming` plus récent.
- `addressOf()` donne l'adresse publique d'un enregistrement, vers laquelle les liens sont réécrits ; null quand il
  n'en a pas.
- Chaque identifiant donné fait de 1 à 191 octets d'UTF-8 imprimable. Ce que lance le site cible n'est pas intercepté.
- Vérifiez vous-même le type des octets d'un média avant de les servir : le type qu'un paquet déclare est la parole du
  site source, pas un fait.

## Implémenter la table des correspondances

- Indexez-la par l'identifiant du site source et la clé de l'élément, `kind:id`, unique ; la valeur est l'identifiant
  de l'enregistrement sur le site cible.
- `remember()` remplace la valeur qu'avait un élément ; `forget()` la retire, quand le site cible supprime
  l'enregistrement et veut que le prochain transfert le crée de nouveau.
- La bibliothèque enregistre chaque élément dès qu'il est créé : gardez la table dans la même base de données que les
  enregistrements, pour qu'un import arrêté à mi-chemin reprenne.
