<!-- phil-dev source-sha256=3e31967c38c5c9e31b103589c49cec35e6e107c679f3198e9fe5ef2fabde21fc -->
<!-- phil-dev source-sha256=0 -->
# Mise à niveau

[English](UPGRADE.md)

Ce qui change d'une version mineure de `phil/forms-autosave-bundle` à la suivante, et ce qu'une application en fait. Le
[journal des modifications](CHANGELOG.fr.md) liste chaque changement.

## De la 0.5 à la 0.6

1. **Compilez de nouveau les ressources avec le déploiement** (`asset-map:compile`) : le contrôleur et les points de
   terminaison de la 0.6 vont ensemble. La table ne change pas.
2. **Si `phil/privacy-bundle` est installé et le stockage serveur activé**, sans `server.owner`, un brouillon appartient
   à la personne courante. La classe de vos utilisateurs implémente `DataSubjectUser`, ou votre application nomme son
   propre `CurrentDataSubject` ; sinon, les pages de ces formulaires s'arrêtent avec un message qui le dit. Quand cet
   identifiant n'est pas l'identifiant d'utilisateur de Symfony Security, les brouillons déjà sur le serveur ne sont
   plus trouvés et expirent après `ttl`. Pour garder le propriétaire d'avant, nommez-le, en sachant qu'une demande ne
   trouve alors que les brouillons des personnes dont les deux identifiants sont les mêmes :

   ```yaml
   phil_forms_autosave:
       server:
           owner: Phil\FormsAutosaveBundle\Infrastructure\Security\TokenDraftOwner

   services:
       Phil\FormsAutosaveBundle\Infrastructure\Security\TokenDraftOwner:
           arguments: ['@security.token_storage']
   ```

3. **Si votre application implémente `DraftStore`**, ajoutez `ofOwner(string $owner): array`, tous les brouillons d'un
   propriétaire par clé, et `deleteOwner(string $owner): int`, qui les supprime et dit combien.
4. **Si votre application dessine son propre avis**, rien n'est exigé : le contrôleur y ajoute le bouton `retry`. Pour le
   placer vous-même, donnez à un bouton caché la cible `retry` et l'action `retry`, comme le fait `status.html.twig`.
5. **Si votre code attend une première révision de 1**, dans un essai par exemple, lisez celle que retourne
   `Drafts::save()`.
6. **Si `kernel.secret` ou `secret` change**, mettez celui d'avant dans `previous_secrets`. Voir
   [Changer le secret](doc/fr/configuration.md#changer-le-secret).
