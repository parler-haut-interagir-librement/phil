# Upgrade

[Français](UPGRADE.fr.md)

What changes from one minor version of `phil/forms-autosave-bundle` to the next, and what an application does about it.
The [changelog](CHANGELOG.md) lists every change.

## From 0.5 to 0.6

1. **Compile the assets again with the deployment** (`asset-map:compile`): the controller and the endpoints of 0.6 go
   together. The table does not change.
2. **If `phil/privacy-bundle` is installed and the server store on**, without a `server.owner`, a draft belongs to the
   current data subject. Your user class implements `DataSubjectUser`, or your application names its own
   `CurrentDataSubject`; otherwise the pages of these forms stop with a message that says so. When that identifier is not
   the user identifier of Symfony Security, the drafts already on the server are no longer found, and expire after `ttl`.
   To keep the owner as it was, name it, knowing that a request by data subject then finds only the drafts of the people
   whose two identifiers are the same:

   ```yaml
   phil_forms_autosave:
       server:
           owner: Phil\FormsAutosaveBundle\Infrastructure\Security\TokenDraftOwner

   services:
       Phil\FormsAutosaveBundle\Infrastructure\Security\TokenDraftOwner:
           arguments: ['@security.token_storage']
   ```

3. **If your application implements `DraftStore`**, add `ofOwner(string $owner): array`, every draft of an owner by key,
   and `deleteOwner(string $owner): int`, which deletes them and tells how many.
4. **If your application draws its own notice**, nothing is required: the controller adds the button `retry` to it. To
   place it yourself, give a hidden button the target `retry` and the action `retry`, as `status.html.twig` does.
5. **If your code expects a first revision of 1**, in a test for example, read the one `Drafts::save()` returns.
6. **If `kernel.secret` or `secret` changes**, put the one before in `previous_secrets`. See
   [Changing the secret](doc/configuration.md#changing-the-secret).
