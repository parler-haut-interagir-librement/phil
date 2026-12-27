# Messages

The messages of the site — its buttons, titles and errors — are translated on the same pages, one document per domain:
`messages:messages` for the domain `messages`.

The site always reads its catalogue files. A translation made on the pages reaches the public once it is written to
them, reviewed as code and deployed: nothing goes around version control.

## Read the files, then write them

```sh
bin/console phil:translation-ui:import-messages messages fr
bin/console phil:translation-ui:export-messages messages fr --format=yaml --dry-run
bin/console phil:translation-ui:export-messages messages fr --format=yaml
```

The import reads the translations the files already have. A message a person already translated otherwise on the pages is
left alone and named.

The export writes the file of the domain again, in the format you name. Name the one the file already has: with
another, the domain would have two files. Comments are lost, and nested keys become flat. A message without a
translation, or whose source changed, keeps what the file says. `--only-reviewed` leaves out the translations nobody
approved.

Name in `phil_translation_ui.domains` the domains of your application only. A domain also filled by a library, such as
`validators`, would have the messages of that library copied into your files.

The source language needs its own file: a message whose identifier is its English text, without an English file, is not
found.

## Plurals

The page of a message shows what it gives for 0, 1, 1.0, 1.5, 2, 3, 5, 11, 21, 100 and a million, with the form the
language uses for each. 1.0 is there on purpose: English says "1 star" but "1.0 stars". A message about ranks, such as
"1st", is shown for whole numbers only. A number without a form is said so.

Both formats are read: ICU, in the files named `messages+intl-icu`, and the one of Symfony, whose forms are separated
by `|` around `%count%`.
