# Upgrade

[Français](UPGRADE.fr.md)

What changes from one minor version of `phil/forms-bundle` to the next, and what an application does about it. The
[changelog](CHANGELOG.md) lists every change.

## From 0.5 to 0.6

1. **Run the migration with the deployment.** `doctrine:migrations:diff` writes it: it adds the column `sent_key` to
   `phil_form_entry`, null for the entries already kept, with a unique index. Without it, every reading of an entry
   fails.
2. **If your application implements `FormRepository`**, `about()` now takes any number of digests:
   `about(string $subject, string ...$emailDigests): array`. An entry sent without an identifier is found by any of them;
   without a digest, only the identifier is looked up. A call with one digest is unchanged.
3. **If `kernel.secret` or `digest_key` changed** while entries were kept, put the key before in
   `previous_digest_keys`: the requests by address find those entries again. `phil:forms:rekey-addresses --write` then
   recomputes their digests, and the old key can leave. See
   [Changing the key](doc/entries.md#changing-the-key-of-the-addresses).
4. **If your application has its own copy of `_form.html.twig`**, show `replayed`, true when the page was already sent:

   ```twig
   {%- if replayed ?? false %}
       <p class="phil-form__replayed" role="status">{{ 'phil_forms.replayed'|trans({}, 'phil_forms') }}</p>
   {%- endif %}
   ```
