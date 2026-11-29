<!-- phil-dev source-sha256=1a448157b6a444dabd95629cabaf6701f50cc73667863a9d844d0f518af2b116 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Lire votre propre contenu | Construisez des `Block` à partir de ses blocs, avec les identifiants que la page leur donne, puis un `Document` avec eux |
| Dire où en est le lecteur | Envoyez depuis la page le bloc en vue et son décalage, et construisez la position avec `Document::positionAt()` |
| Stocker la progression | Stockez `Progress::toString()` à côté du lecteur et du document, et relisez-la avec `fromString()` |
| Compter un début ou un achèvement | Répartissez chaque événement de `ProgressUpdate::$events` à vos écouteurs |
| Marquer une page lue avant sa toute fin | Passez à `record()` un pourcentage d'achèvement inférieur à 100 |
| Proposer de continuer | Montrez un lien vers la position de `Progress::resume()` quand sa localisation n'est pas perdue |
| Montrer le temps restant | Appelez `Document::minutesLeft()` avec la vitesse propre au lecteur |
| Montrer une barre de progression | Copiez la recette CSS de [Barre de progression](progress-bar.md) |
| Formuler le pourcentage, le temps restant et l'ancrage | Traduisez-les dans l'application |

## Ce qui est stable

- Les valeurs de `Anchoring`, utilisables comme colonnes de base de données et comme clés de traduction.
- Le texte stocké de `Progress` :
  `{"block":"<id>"|null,"offset":<int>,"quote":"<text>","percent":<0-100>,"updated":<unix time>|null,"completed":<unix time>|null}`.
- Les poids du pourcentage lu : les caractères de chaque bloc plus un.
- Les règles d'enregistrement : le pourcentage le plus loin ne baisse jamais, l'achèvement est donné une seule fois, une
  position en retard ne remplace pas une position plus récente.

## Exceptions

Chaque exception implémente `Exception\ReadingProgressExceptionInterface` :

- `Exception\InvalidDocument` : un identifiant, un bloc, un texte, une taille ou une vitesse de lecture hors de ses
  bornes ;
- `Exception\InvalidPosition` : un identifiant de bloc, un décalage ou une citation hors de ses bornes, ou un bloc que
  le document ne contient pas ;
- `Exception\InvalidProgress` : un identifiant de lecteur ou un pourcentage d'achèvement hors de ses bornes, ou une
  progression stockée qui ne se relit pas ; quand le texte n'était pas du JSON, la `JsonException` est l'exception
  précédente, et quand il contenait une position hors de ses bornes, c'est l'`InvalidPosition`.
