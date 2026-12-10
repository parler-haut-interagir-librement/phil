# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Add a rule of the house style | Write a `Phil\EasyRead\Contract\RuleInterface` service and name it under `rules.custom` |
| Keep the versions elsewhere | Alias `Phil\EasyRead\Contract\EasyReadStoreInterface` to your own service |
| Listen to the workflow | Subscribe to `VersionDrafted`, `VersionValidated` and `VersionWithdrawn` of `phil/easy-read`, dispatched by the `event_dispatcher` service |
| Change the markup of the version | Override `templates/bundles/PhilEasyReadBundle/version.html.twig` |
| Change the words | Override the keys of the translation domain `phil_easy_read` |
| Build the forms otherwise | Extend `DraftType`, `ReviseType`, `JustificationsType` or `ReviewType` with a form type extension |

A rule finds nothing it does not know how to read: a rule of the house style written for French returns no finding for
another language. Its identifier names its justifications; `JustificationsType` shows it as its label, since only the
rules of the library have a translation.
