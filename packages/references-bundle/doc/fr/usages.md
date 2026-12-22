<!-- phil-dev source-sha256=19175826015dcda59a6cc5c8581d9af4f216e0e07bab6b24f8ecafb4bb259f99 -->
# Usages

| Méthode | Ce qu'elle donne |
|---|---|
| `usagesOf($target)` | Où une ressource est utilisée, par source puis par champ, chaque usage avec sa force (`strength`) |
| `assertUnused($target, $leaving)` | Rien, ou `StillReferenced` quand une référence forte l'utilise ; les sources de `$leaving` disparaissent avec elle |
| `broken()` | Les usages, forts ou faibles, dont la cible a disparu, pour les genres que connaît une cible : on demande une fois à chaque cible si elle existe, puis on lit d'un coup les usages de chaque cible disparue, par paquets de 500 cibles par genre |
| `refresh($source)`, `forget($source)` | Vers quoi pointe maintenant une source, en n'écrivant que les changements ; plus rien |
| `forgetSource($reference)` | Plus rien, pour une source connue par sa référence |
| `referenceOf($resource)`, `sourceOf($source)` | La référence qu'une cible ou un collecteur donne à un objet |

`StillReferenced` nomme les trois premières sources et combien d'autres restent : *image:hero is still used by
page:about (blocks.1.image), page:home (hero) and 2 more.* Sa propriété `usages` les contient toutes ; les
références faibles n'en font pas partie.

```bash
bin/console phil:references:check
# page:about (blocks.2.image) → image:gone, gone
# page:about (related.0) → page:old, gone (weak)
```

La commande échoue tant qu'un lien fort est rompu : lancez-la dans une tâche planifiée, et corrigez les sources qu'elle
nomme. Un lien faible rompu est listé, marqué `(weak)`, sans la faire échouer : supprimer sa cible était permis.
