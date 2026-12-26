# Upgrading

## From 0.1 to 0.2

**Before you deploy**, check that `var/secrets-rotation/`, or your `directory`, is shared between releases. If it was
recreated at each deployment, your keys were replaced each time without a word; the command now fails instead.

**The first installation** needs `phil:secrets-rotation:advance --init`, once, by hand. That includes a new environment
and a continuous integration that starts from an empty store. An installation that has its rings changes nothing: leave
`--init` out of the deployment script. The daily schedule logs an error, and creates nothing, on an empty store.

**A service that decrypts or searches a lookup list** with `KeyRings::materials()` takes `readingMaterials()` instead:
see [Extension points](extension-points.md#reading-what-an-old-key-wrote). Keep `materials()` to check signatures.

**Rings of 24 keys or more** no longer rotate. `phil:secrets-rotation:status` names the secrets whose
`retirement_window` is too long for their `max_age`.

**A monitor that reads the JSON** of `phil:secrets-rotation:status` may meet a secret with only `secret` and `error`.
