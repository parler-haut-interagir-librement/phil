<!-- phil-dev source-sha256=e20fe86035abb81c7734c483e2c1a56e09e4acd6892da46c60705e714ad33f99 -->
# Vie privée

Avec phil/privacy-bundle installé et le magasin `doctrine`, `Infrastructure\Privacy\UserBlocksPrivacy` répond à ses
demandes d'accès et d'effacement comme module `user_blocks`, la personne concernée étant l'identifiant du membre.
Mettez `privacy.enabled: false` pour y répondre vous-même.

## Export

L'export donne ce que le membre a choisi :

```json
{
    "restrictions": [
        {"kind": "member", "target": "member-2", "level": "block", "since": "2026-06-01T10:00:00+00:00", "until": null},
        {"kind": "domain", "target": "example.com", "level": "mute", "since": "2026-06-01T10:00:00+00:00", "until": "2026-07-01T00:00:00+00:00"}
    ],
    "keyword_filters": [
        {"id": "01JD5Z…", "since": "2026-06-01T10:00:00+00:00", "until": null, "title": "Spoilers", "keywords": [{"keyword": "finale", "whole_word": true}], "contexts": ["feed"], "action": "hide", "expires_in": null}
    ]
}
```

Il ne donne jamais les mesures que d'autres membres tiennent sur lui : une mesure est privée à qui la tient, et la
librairie n'en dit jamais rien à sa cible. Un membre qui ne tient rien reçoit un export vide, comme un identifiant
qu'aucun membre ne peut avoir, une adresse courriel par exemple. Une mesure ou un filtre fini mais pas encore purgé
est encore listé : sa ligne garde encore les données.

## Effacement

L'effacement supprime les mesures que tient le membre, celles que d'autres membres tiennent sur lui comme membre, et
ses filtres de mots, dans une seule transaction. Les mesures tenues sur un groupe ou un domaine restent : elles ne
nomment aucun membre. Le relancer ne trouve rien de plus et rapporte les mêmes effets :

| Magasin | Effet |
|---|---|
| `<prefix>restriction` | `deleted` |
| `<prefix>filter` | `deleted` |

Sans phil/privacy-bundle, appelez `UserBlocks::forgetMember()` quand un compte est effacé.

## Mesures de l'instance

L'export donne aussi, sous `instance_lifts`, le genre et la
cible de chacune que le membre a levée pour lui-même, et l'effacement retire ces levées de `<prefix>instance_lift`,
même une fois les [mesures de l'instance](instance.md) éteintes.
Les mesures de l'instance n'appartiennent à aucun membre et ne sont jamais exportées.
