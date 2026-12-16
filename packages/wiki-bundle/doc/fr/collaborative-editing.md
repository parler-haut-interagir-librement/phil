<!-- phil-dev source-sha256=951b5cc294b78048b6fb30ad82b64495d8ff8bb22723d0f9fc5223948313cb89 -->
# Modification à plusieurs

Avec `phil/edit-lock-bundle`, plusieurs membres modifient une page à la fois, un rédacteur par bloc. Activez le
magasin de blocs du wiki et donnez-le au bundle des verrous :

```yaml
# config/packages/phil_wiki.yaml
phil_wiki:
    edit_lock:
        enabled: true

# config/packages/phil_edit_lock.yaml
phil_edit_lock:
    block_store: Phil\WikiBundle\Integration\EditLock\WikiBlockStore
```

La ressource d'une page est le préfixe suivi de son identifiant, que `WikiBlockStore::resource()` donne au contrôleur
de la page :

```php
$collaboration = ClientConfig::for($blockStore->resource($page->id()), $holder);
```

Chaque bloc qu'un rédacteur enregistre sous un bail est écrit dans la page comme un enregistrement automatique : à la
place de sa copie, où qu'il soit imbriqué ; après le bloc nommé, dans la liste qui le porte ; ou en premier en haut.
Un bloc retiré quitte la liste qui le portait. Dans la fenêtre de `coalesce_seconds`, les enregistrements d'un
rédacteur modifient sa dernière révision. Le rédacteur est le détenteur du bail, dont l'identifiant est un membre ; la
politique décide si ce membre modifie la page.

Un bloc qui porte des blocs — une bascule, des colonnes — est enregistré et retiré avec eux :
`WikiBlockStore::descendants()` donne à `phil/edit-lock-bundle` les blocs qui y sont imbriqués dans la dernière
révision, et l'enregistrement ou le retrait est refusé tant qu'un autre rédacteur détient l'un d'eux.

Un nouveau bloc mis en premier dans une liste imbriquée est refusé : l'éditeur l'enregistre après un frère, ou
enregistre le bloc qui porte la liste.

Toute autre ressource va au magasin nommé par `edit_lock.next`, quand il y en a un. Avec le magasin Doctrine des baux,
gardez les tables du wiki sur la même connexion, pour que chaque écriture fasse partie de la transaction de la
réclamation qui a vérifié le bail.
