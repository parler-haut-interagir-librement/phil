# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the pages in a database | Implement `LandingPageStore`, for instance over a table of documents written by `LandingPageJson` |
| Show the site's forms | Implement `FormEmbedder`: it receives the handle of the form and returns its HTML, escaped by the embedder |
| Style the sections with the theme's own class names | Give `LandingPageRenderer` another `classPrefix` |
| Bound the pages otherwise | Give `LandingPageJson` other `Limits` |
| Add a section of your own | Implement `Section`; `LandingPageJson` and `LandingPageRenderer` refuse it with `UnsupportedSection`, so write and render pages that hold it with your own code |
