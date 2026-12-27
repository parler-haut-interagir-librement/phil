# Testing

The package is tested with `phil/translation-bundle` in a Symfony application, on SQLite, MySQL, MariaDB and PostgreSQL,
and its pages in a browser, 320 pixels wide and by the keyboard alone.

In an application, test your `DocumentProvider` first: `find()` must give back each content `references()` names, with the
same reference, and `null` for the reference of another provider. Then test your `TranslationPolicy`: every page asks it.
