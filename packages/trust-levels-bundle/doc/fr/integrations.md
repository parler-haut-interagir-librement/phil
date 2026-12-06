<!-- phil-dev source-sha256=b40639bdb49983cbb25804f72fea8afe33c9cf86c40596cbae3616027bb7ee13 -->
# Modération et autres paquets

## Les masqueurs de confiance de phil/moderation-bundle

phil/moderation-bundle laisse un membre de confiance masquer un contenu sur-le-champ ; le contenu attend dans la file
jusqu'à ce qu'un modérateur le rétablisse ou le confirme. Qui est de confiance, c'est son port `TrustedHiders`, qui ne
fait confiance à personne par défaut.

Avec les deux bundles installés et `moderation.enabled`, le port pointe vers `TrustLevelsTrustedHiders` : un membre peut
masquer dès que son niveau ouvre `hide_content` — `regular` sur l'échelle par défaut —, ou le privilège fixé sous
`moderation.privilege`. Un identifiant que les niveaux de confiance refusent n'a la confiance pour rien. Un alias que
l'application a fixé vers son propre service reste : le bundle ne remplace que le `NoTrustedHiders` par défaut.

## Les pseudonymes

Avec `pseudonyms.key` fixée, le service `Pseudonyms` de phil/trust-levels est enregistré sur le magasin configuré : un
membre dont le niveau ouvre `pseudonym` contribue dans un contexte sous un pseudonyme que personne ne peut relier à lui
ni à ses autres contextes sans la clé. La modération démasque un pseudonyme en donnant une raison ; `PseudonymAssumed`
et `PseudonymUnmasked` sont envoyés au répartiteur d'événements de Symfony pour le journal d'audit.

```php
$handle = $pseudonyms->mask($member, 'course:intro-php')->handle;
$member = $pseudonyms->unmask($handle, 'course:intro-php', $moderator, 'Harassment report 42');
```

Gardez la clé dans le coffre des secrets et ne la changez jamais : une nouvelle clé donne à chaque membre de nouveaux
pseudonymes.

## Exportation et effacement

Avec phil/privacy-bundle installé et le magasin `doctrine`, `TrustLevelsPrivacy` répond à ses deux contrats pour le
module `trust_levels`, la personne concernée étant l'identifiant du membre.

L'exportation contient, pour le membre visé par la demande :

| Clé | Contenu |
|---|---|
| `level` | Le niveau, depuis quand, depuis quand il n'est plus atteint pendant que sa grâce court, et la fixation faite à la main — genre, niveau, raison, moment —, jamais qui l'a faite |
| `pins_set` | Les fixations que le membre a faites pour d'autres, de la plus ancienne à la plus récente : genre, niveau, raison, moment, jamais le membre visé |
| `pseudonyms` | Les pseudonymes qu'il porte : contexte, poignée et depuis quand, par contexte puis par poignée |

Une partie où le membre n'a rien est laissée de côté ; un membre que les tables ne connaissent pas donne une
exportation vide.

L'effacement s'exécute sous le verrou du membre, pour qu'aucune évaluation ne réécrive la ligne :

| Magasin | Effet |
|---|---|
| `<prefix>member` | Supprimé : la ligne du membre, son niveau, sa grâce et sa fixation |
| `<prefix>member.pin_by` | Caviardé : les fixations que le membre a faites pour d'autres nomment `[erased]` |
| `<prefix>pseudonym` | Supprimé : les enregistrements des pseudonymes qu'il porte |

**Un pseudonyme ne survit pas à l'effacement.** Le contenu publié sous lui reste à son propre module, qui en répond ;
aucun modérateur ne peut plus lever le masque de la poignée. Une application qui doit garder le lien pour une enquête
ouverte fixe `privacy.enabled: false` et répond avec son propre effaceur, en déclarant les pseudonymes `Survives`.

Un identifiant qu'aucun membre ne peut avoir — une adresse courriel, plus de 191 octets — n'exporte rien et n'efface
rien. L'effacement peut être rejoué : il ne trouve rien de plus et rend le même rapport. Avec le magasin `memory`, rien
n'est enregistré.

## Avis d'un changement

Avec phil/notifications-bundle enregistré et `notifications.enabled`, `TrustChangeNotifier` écoute `TrustLevelChanged`
et avise le membre, dans le centre du site et par courriel :

| Type | Quand | Importance |
|---|---|---|
| `trust_levels.raised` | Le niveau a monté — « vous pouvez maintenant publier des liens » | `medium` |
| `trust_levels.lowered` | Le niveau a baissé, par l'activité ou à la main | `high` |

Le bundle déclare les deux types à phil/notifications-bundle ; l'application peut changer leurs canaux sous
`phil_notifications.types`. La notification porte sur le niveau atteint, le sujet `trust_level:<level>`, dont le
résolveur de l'application donne le libellé et la page. Ses données ne contiennent que des identifiants :

| Clé | Contenu |
|---|---|
| `from`, `to` | L'ancien et le nouveau niveau |
| `reason` | `promoted`, `demoted`, `granted`, `restricted` ou `released` |
| `privileges` | Les privilèges ouverts par une montée, ou fermés par une baisse, séparés par `:` ; absent quand il n'y en a pas |
| `more` | Le nombre de privilèges qui n'ont pas tenu dans 190 caractères, quand certains n'y tiennent pas |

La raison écrite par un modérateur et son identité ne voyagent jamais. Un membre dont une notification ne peut pas
porter l'identifiant — plus de 190 octets, ou autre chose que des lettres ASCII, des chiffres, `_`, `.`, `:` et `-` —
n'est pas avisé, et le changement tient.

```yaml
# translations/phil_notifications+intl-icu.en.yaml
trust_levels.raised.title: 'You are now {to}'
trust_levels.raised.body: 'New rights: {privileges}'
trust_levels.lowered.title: 'You are now {to}'
trust_levels.lowered.body: 'Rights withdrawn: {privileges}'
```

## Les paquets qui demandent un privilège

Le bundle enregistre `Phil\TrustLevels\TrustLevels` et `Phil\TrustLevels\TrustLadder` comme services. Un paquet qui
vérifie un privilège en interrogeant `TrustLevels` — phil/groups-bundle pour `create_group`, par exemple — lit les
niveaux que garde le bundle, sans autre configuration.

## Annoncer un changement

`TrustLevelChanged` porte le `TrustChange` : les niveaux avant et après, les privilèges `unlocked` et `lost`, et la
raison donnée à la main. Les avis du bundle l'écoutent quand phil/notifications-bundle est là ; écoutez-le vous-même
pour annoncer un changement autrement.

```php
#[AsEventListener]
public function onTrustLevelChanged(TrustLevelChanged $event): void
{
    foreach ($event->change->unlocked as $privilege) {
        // notify $event->change->member
    }
}
```
