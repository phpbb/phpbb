# schema.org JSON-LD

phpBB outputs schema.org JSON-LD for normal topic pages (`DiscussionForumPosting`), public forum pages (`CollectionPage` with an `ItemList` of visible topics) and public profile pages (`ProfilePage`) when the ACP option "Enable schema.org JSON-LD structured data" (`load_schema_org`) is enabled. Core markup is emitted by prosilver using `styles/prosilver/template/schema_org.html`.

## Extension API

Extensions can output their own JSON-LD without duplicating escaping logic. The core provides:

- the `schema_org.json_ld_encoder` service (`phpbb\schema_org\json_ld_encoder`), whose `encode(array $data): string` method returns JSON that is safe inside `<script type="application/ld+json">`;
- the Twig filter `schema_org_json`, which uses the same encoder and returns an empty string if encoding fails.

The `<script>` tag must be created in Twig, not in PHP.

### PHP example

```php
$schema = [
	'@context' => 'https://schema.org',
	'@type'    => 'WebPage',
	'name'     => $page_title,
	'url'      => $page_url,
];

$template->assign_vars([
	'EXT_SCHEMA_ORG_DATA' => $schema,
]);
```

### Twig example

```twig
{% if EXT_SCHEMA_ORG_DATA %}
<script type="application/ld+json">{{ EXT_SCHEMA_ORG_DATA|schema_org_json }}</script>
{% endif %}
```

## Rules and responsibilities

- The extension chooses the appropriate schema.org type (`WebPage`, `Article`, `CollectionPage`, etc.), builds the data array, and passes it to its own Twig template or template event.
- The core does not automatically detect or mark up extension pages.
- `load_schema_org` controls only core markup. It is not a global switch for extension markup; each extension should provide its own setting if needed.
- Several `<script type="application/ld+json">` blocks on one page are valid, but do not duplicate the same core entity (for example a `DiscussionForumPosting` for the current topic or the current profile's `ProfilePage`).
- Build absolute URLs without session IDs and with raw `&` characters, and use plain text without HTML or BBCode for text properties.
- If an extension needs multiple blocks or a custom graph, it can output several script blocks or use `@graph`.
