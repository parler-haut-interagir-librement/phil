# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Store the information | Keep `AccessibilityInfoJson::encode()` in a JSON column, beside the venue or the event |
| Store the photos and the map | Keep the files in the application, and give their references to `Photo::of()` and `withLayout()` |
| Publish the page | Render the information with the application's templates and language, from the `Feature` values |
| Publish structured data | Put `View\SchemaOrg::amenityFeatures()` in the `amenityFeature` of the place's JSON-LD |
| Track what is missing | Show `gaps()` to the organiser, with each clause, until `isComplete()` |
| Announce a disruption | Add a `Disruption` as soon as it is known; show `currentDisruptions()` on the page and at the doors |
| Ask visitors their needs | Answer them with `answer()`; keep the needs, which are personal data, only as long as the visit requires |
| Export to OpenStreetMap | Map `Level` to `wheelchair=*` and the toilets to `toilets:wheelchair=*`, in the application |
