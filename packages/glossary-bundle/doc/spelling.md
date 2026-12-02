# Spellings to correct

A term lists the spellings an editor should not use — `BANQ` for `BAnQ`. A draft gets proposals, an editor accepts
some, and they are applied:

```php
$scope = $glossary->scope('fr');
$suggestions = $glossary->suggestSpellings($draftHtml, $scope);

foreach ($suggestions as $suggestion) {
    // $suggestion->offset    where it starts, in bytes of the HTML
    // $suggestion->found     what is written there, as "BANQ"
    // $suggestion->preferred the spelling the glossary keeps, as "BAnQ"
    // $suggestion->slug      the slug of its term
}

$html = $glossary->applySpellings($draftHtml, $accepted);
```

## What is read

- A spelling to correct compares **as written**, its case included: `BANQ` is proposed for correction, `BAnQ` is
  not. It is found as a whole word, through the same forms of HTML text as [linking](linking.md).
- **Quotations keep the spelling of their source**: the content of `blockquote`, `q` and `cite` is never read, nor
  code (`code`, `pre`, `kbd`, `samp`, `var`), form controls, `svg`, `math`, `template`, the raw text elements, or an
  element marked `data-glossary="off"`; `spelling.skip` adds elements of the application. Links and headings are read.
- A text longer than `linking.max_length`, or not valid UTF-8, gets no proposal.

## Applying

`applySpellings()` applies the accepted proposals from the end of the text to its start, writing the preferred
spelling escaped for HTML. A proposal whose text is no longer at its offset — the draft changed since it was
checked —, or that overlaps one applied already, is left out.
