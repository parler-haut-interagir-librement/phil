# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `LandingPage` | A page: its slug, title, description, sections, schedule, noindex, address after expiry and campaign. |
| `Schedule` | When a page is live: from its publication, up to its expiry. |
| `PageState` | Scheduled, live or expired. |
| `Limits` | The bounds of a page and of a document, and their check. |
| `LandingPageJson` | Reads and writes a page as JSON, within the limits. |
| `LandingPageStore` | Where the application keeps its pages, by slug. |
| `InMemoryLandingPageStore` | Pages kept for the length of a process. |
| `LandingPageResolver` | Answers a visit from the page's schedule, or shows it as a preview. |
| `Resolution` | The status of the answer, the page to show or the address to send to. |
| `Section\Section` | One section of a page. |
| `Section\SectionKind` | Hero, proof, benefits, call to action, questions or form. |
| `Section\Hero` | The headline, a lead, the main action and a picture. |
| `Section\Proof` | Signed testimonials. |
| `Section\Testimonial` | A quote, its author and the author's role. |
| `Section\Benefits` | What the visitor gains, as a list. |
| `Section\Benefit` | A benefit's title and text. |
| `Section\CallToAction` | The action again, with a title and a note. |
| `Section\Faq` | Questions, each answer folded under its question. |
| `Section\Question` | A question and its answer. |
| `Section\Form` | A form of the site, named by its handle. |
| `Section\Action` | A link: a label and a safe address. |
| `Section\Image` | A picture: its address, its text alternative and its size. |
| `Rendering\LandingPageRenderer` | Writes a page as plain HTML with the theme's classes. |
| `Rendering\RenderedPage` | The body, the head and the headers of a rendered page. |
| `Rendering\FormEmbedder` | Shows a form of the site inside a page. |
| `Exception\LandingPagesException` | Every exception of the package. |
| `Exception\InvalidLandingPage` | A page, a section or a document that breaks the format or a limit. |
| `Exception\FormsUnavailable` | A page shows a form and the renderer has no `FormEmbedder`. |
| `Exception\UnsupportedSection` | A section of the application's own reached the JSON format or the renderer. |
