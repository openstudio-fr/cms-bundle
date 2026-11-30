# Read API

Three JSON routes let an application whose front is separate (a JavaScript front, a mobile app) read a page and a menu and post a form. They exist on a Symfony host only and are added by `SymfonyRoutes::configure()`.

| Route | Method and path | Controller |
|---|---|---|
| `cms.api.page` | `GET`, `HEAD` `/api/cms/page?path=/address` | [`PageApiController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/ReadApi/PageApiController.php) |
| `cms.api.menu` | `GET`, `HEAD` `/api/cms/menus/{code}?locale=fr_FR` | [`MenuApiController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/ReadApi/MenuApiController.php) |
| `cms.api.form` | `POST` `/api/cms/forms/{code}` | [`FormApiController`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/ReadApi/FormApiController.php) |

Every answer, errors included, is `application/json`, carries `X-Robots-Tag: noindex` and is encoded with unescaped slashes and unicode ([`ApiResponse`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Symfony/ReadApi/ApiResponse.php)). Another method answers 405. The behaviour is held by [`demo/tests/Front/ReadApiTest.php`](https://github.com/openstudio-fr/cms-bundle/blob/main/demo/tests/Front/ReadApiTest.php), [`demo/tests/Front/FormSubmitTest.php`](https://github.com/openstudio-fr/cms-bundle/blob/main/demo/tests/Front/FormSubmitTest.php) and the contracts [`Tests/Contract/ReadApi/`](https://github.com/openstudio-fr/cms-bundle/tree/main/Tests/Contract/ReadApi).

The JSON examples below show the keys and types the code writes; the values are illustrative.

## GET /api/cms/page

The query parameter `path` is the address a visitor asks for, starting with `/`, percent-encoded as in a URL. There is no `locale` parameter: the language comes from the address, and from the visitor for `/`.

| Case | Status | Body |
|---|---|---|
| A page live at that address | 200 | The page payload |
| A former address, a trailing slash, the home page on its own address | 200 | `{"status": 301, "location": "<absolute URL>"}`. There is no `Location` header: the client follows the body |
| `path` missing, empty, not starting with `/`, or not a string | 400 | `{"status": 400}` |
| No live page, and no 404 page configured, or a path under `/admin` or `/api` | 404 | `{"status": 404}` |
| No live page, and `404_page_id` set and published in the visitor's language | 404 | The page payload of the 404 page, with `"status": 404` and `"standIn": true` |
| Site closed | 503 | See [Closed site](#closed-site) |

The page payload ([`PagePayload`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/ReadApi/PagePayload.php)):

```json
{
    "status": 200,
    "locale": "fr_FR",
    "page": {
        "id": 12,
        "type": "default",
        "title": "Atelier",
        "chapo": "<p>Summary of the page</p>",
        "titleBand": true,
        "fields": [{"code": "duration", "label": "Durée", "text": "2 h"}],
        "documents": [{"title": "Brochure", "url": "/cms/documents/3/brochure.pdf", "size": 48213, "mime": "application/pdf"}],
        "provenance": null,
        "aiLabel": ""
    },
    "html": "<div class=\"cms-page-content\">...</div>",
    "stylesheets": ["/cms/blocks.css?v=431cc8b192d3"],
    "head": {
        "pageId": 12,
        "locale": "fr_FR",
        "languageCode": "fr",
        "title": "Atelier",
        "description": "",
        "metaRobots": null,
        "robotsHeader": null,
        "canonical": "https://www.example.com/atelier",
        "canonicalIsDefault": true,
        "alternates": [
            {"locale": "fr_FR", "hreflang": "fr-FR", "url": "https://www.example.com/atelier"},
            {"locale": "en_US", "hreflang": "en-US", "url": "https://www.example.com/workshop"}
        ],
        "xDefault": "https://www.example.com/atelier",
        "shareTitle": "Atelier",
        "shareDescription": "",
        "shareImage": null,
        "shareType": "article",
        "twitterCard": "summary_large_image",
        "siteName": "My site",
        "structuredData": {"@context": "https://schema.org/", "@type": "WebPage", "url": "https://www.example.com/atelier", "name": "Atelier", "description": null},
        "breadcrumb": [{"url": "https://www.example.com/atelier", "title": "Atelier"}],
        "standIn": false
    },
    "alternates": [
        {"locale": "fr_FR", "code": "fr", "title": "Français", "url": "https://www.example.com/atelier", "current": true},
        {"locale": "en_US", "code": "en", "title": "English", "url": "https://www.example.com/workshop", "current": false}
    ],
    "standIn": false
}
```

| Key | Content |
|---|---|
| `page.type` | The code of the page type |
| `page.chapo` | The summary, HTML, or `null` |
| `page.titleBand` | `false` when the page opens on its own sections and its title is hidden |
| `page.fields` | The fields of the page type, in the language of the page |
| `page.documents` | The attached documents, in their order; `mime` falls back to `application/octet-stream` |
| `page.provenance` | `null`, or the four `data-ai-*` attributes of a page written by an AI |
| `page.aiLabel` | The sentence that labels a generated page, or `""` |
| `html` | The published content, with forms and lists of pages drawn. A form carries its stamp (see [Forms](forms.md)) |
| `stylesheets` | The sheets to link, in order: `blocks.css` always, `site-components.css` and `site-styles.css` when they have content |
| `head` | The head of the page, one key per property of [`PageHead`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Page/Head/PageHead.php), as [`PageHeadNormalizer`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Page/Head/PageHeadNormalizer.php) writes it. The rules are on [Front output](front-output.md#the-head-of-a-page) |
| `alternates` | The page in each language it is live in, for a language switcher |

## GET /api/cms/menus/{code}

The query parameter `locale` (a locale such as `fr_FR`, not a code such as `fr`) chooses the language; without it, the visitor's language. A locale the site does not offer answers 404 `{"status": 404}`. An unknown menu code answers 200 with no items.

```json
{
    "code": "footer",
    "locale": "fr_FR",
    "items": [
        {"label": "Contact", "url": "https://www.example.com/contact", "blank": false, "children": []},
        {"label": "Group without a link", "url": null, "blank": false, "children": [
            {"label": "FAQ", "url": "https://www.example.com/faq", "blank": true, "children": []}
        ]}
    ]
}
```

`url` is `null` for an entry with no target. `children` has the same shape, at any depth ([`MenuPayload`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/ReadApi/MenuPayload.php)).

## POST /api/cms/forms/{code}

The same rule as the HTML post of a form ([`FormSubmission`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Form/Front/FormSubmission.php)), answered in JSON. Send a JSON object (`Content-Type: application/json`) or a form-encoded body. The keys are the field names of the form, plus:

- `form_stamp`: the stamp of the hidden `<input name="form_stamp">` that the form in the page payload's `html` carries. It is signed with `kernel.secret`, valid from 3 seconds to 12 hours after the form was drawn, and carries one message.
- `website`: a trap for robots. Leave it empty or absent.

There is no CSRF token. The language of the messages is the visitor's.

```http
POST /api/cms/forms/contact
Content-Type: application/json

{"name": "Jeanne", "email": "jeanne@example.com", "message": "I would like a quote", "website": "", "form_stamp": "<stamp>"}
```

| Status | Body | When |
|---|---|---|
| 201 | `{"status": "sent", "lead": false}` | Kept. `lead` is true when the form reports a lead and consent was given. A filled trap, a bad or replayed stamp answer the same, and nothing is kept |
| 422 | `{"status": "rejected", "errors": {"email": ["This is not an email address."]}, "entered": {...}}` | A field is invalid: one message per field, and what was typed |
| 422 | `{"status": "refused", "message": "...", "entered": {...}}` | A listener of `SubmissionCheckEvent` refused it (a captcha, for one) |
| 429 | `{"status": "throttled", "message": "..."}`, header `Retry-After` in seconds | The sender (this form, this IP address) posted `senderAttempts` messages in `senderMinutes` |
| 410 | `{"status": "closed", "message": "..."}` | The form is closed |
| 404 | `{"status": 404}` | No form with that code |
| 400 | `{"status": 400}` | A JSON body that is not an object |

Every answer is `Cache-Control: no-store` and sets no cookie.

## Closed site

When `maintenance_active` is on, [`MaintenanceListener`](https://github.com/openstudio-fr/cms-bundle/blob/main/src/Vitrine/MaintenanceListener.php) answers every path under `/api/cms/` before the router:

```http
HTTP/1.1 503 Service Unavailable
Content-Type: application/json
Retry-After: 3600
Cache-Control: no-store, private
X-Robots-Tag: noindex

{"status":503}
```

An address of the maintenance allowlist still gets the real answer, and so does a signed-in administrator of the CMS (a user with a read right on at least one section) whose request carries a session. Pages of the site keep the HTML maintenance page (see [Front output](front-output.md#status-codes-and-cache-headers)).

## Caching

A page or menu answer carries `Cache-Tag` and `Surrogate-Key` (`cms`, `cms-menu`, and `cms-page-{id}` for a page). With `http_cache_ttl` above 0, a 200 answer to a request with no session and no cookie is `public, max-age=0, s-maxage=N`; otherwise `private, no-store`. Error answers carry no tag. See [Front output](front-output.md#status-codes-and-cache-headers).

## What your application adds

The bundle has no CORS headers, no authentication and no rate limit on these routes. A front on another origin needs your CORS configuration; a private API needs your firewall rules on `^/api/cms`. The form route has its own limit per sender (above).
