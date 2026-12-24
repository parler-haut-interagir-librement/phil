<!-- phil-dev source-sha256=1b8791dce8922c656d5b25f526011a4a3efcda7d7cf8cd207e4550826f3468d5 -->
# Mesures de l'instance

Les administrateurs mettent en sourdine ou ignorent un groupe ou un domaine — un serveur fédéré qui inonde le site, un
groupe de trolls — pour tous les membres à la fois. Chaque membre peut la lever pour lui-même, depuis sa page de
réglages, et la reprendre plus tard, comme le permettent Mbin et Lemmy.

## Comment elles comptent

`UserBlocks` lit les mesures des membres par `InstanceAwareUserBlocksStore`, qui ajoute celles de l'instance aux deux
lectures qui jugent le contenu et les avis :

- `viewerFilter()` voit chaque mesure de l'instance comme une mesure que tient le lecteur, sauf s'il l'a levée ;
- `recipientsToNotify()` écarte un destinataire lié par une mesure de l'instance sur le groupe ou le domaine du
  contenu.

`UserBlocks::restrictionsOf()` lit le même magasin : elle rend les mesures de l'instance comme si le membre les tenait, et
`lift()` ne peut pas les lever. Pour la liste de ce qu'un membre a pris, lisez `UserBlocksStoreInterface`, comme le fait
la page de réglages.

La mesure propre d'un membre sur la même cible l'emporte : un membre qui met en sourdine un domaine que l'instance
ignore en revoit le contenu. Une mesure propre finie l'emporte encore jusqu'à ce que la purge la retire.

Lever, remplacer et compter les mesures d'un membre ignorent l'instance : un membre ne lève jamais une mesure de
l'instance par `UserBlocks::lift()`, et ces mesures ne comptent pas dans les 10 000 qu'un membre peut tenir.

## Ce que l'instance ne prend pas

- Une mesure sur un membre : bannir un membre est une décision de modération, avec son dossier et son appel.
- Un blocage : seul un membre bloque un autre membre.
- Plus de 1 000 mesures : chaque vérification d'une page les lit toutes.

`InstanceBlockRefused` dit pourquoi.

## Les prendre et les retirer

Jusqu'à ce qu'une page d'administration s'en charge, la commande le fait :

```console
$ bin/console phil:user-blocks:instance                                  # lists them
$ bin/console phil:user-blocks:instance domain spam.example --level=ignore
$ bin/console phil:user-blocks:instance domain spam.example --remove
```

Dans le code, `InstanceBlocks` est un service public : `take()`, `remove()`, `all()`, `on()`, et pour un membre
`liftFor()`, `restoreFor()` et `isLiftedBy()`. Retirer une mesure efface toutes ses levées.

## Les éteindre

```yaml
phil_user_blocks:
    instance:
        enabled: false
```

`UserBlocks` lit alors le seul magasin des membres, et ni `InstanceBlocks` ni la commande ne sont enregistrés. Les
levées déjà gardées restent dans leur table : l'export et l'effacement de phil/privacy-bundle les lisent encore. Sans ce
bundle, appelez aussi `InstanceBlocksStoreInterface::forget()` quand un compte est effacé.
