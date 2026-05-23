# Plugin MVP Spec

## Working name
Mention me pls - WP

## Core problem
WordPress pages often mix theme markup, plugin markup, and weak source metadata. Agents can still read them, but the result is noisy and attribution handling is inconsistent.

## MVP promise
For selected pages, the plugin should provide:
- one clean machine-readable JSON view
- one optional visible source-notice block
- one small set of source and citation fields that site owners can control

## Content model
### Global defaults
- publisher_name
- default_license
- default_source_notice
- endpoint_enabled_by_default

### Per-page overrides
- enabled
- summary
- citation_preferred_text
- source_notice
- source_list

First low-friction implementation detail:
- use one post meta flag such as `_agent_readable_enabled`
- leave the admin UI out of the first sandbox pass

## JSON contract
```json
{
  "page_id": 123,
  "post_type": "post",
  "title": "Example title",
  "summary": "Short summary of the page.",
  "canonical_url": "https://example.com/example-title/",
  "author_name": "Example Author",
  "publisher_name": "Example Publisher",
  "published_at": "2026-05-05T03:07:00Z",
  "updated_at": "2026-05-05T03:07:00Z",
  "language": "en",
  "license": "All rights reserved",
  "citation_preferred_text": "Cite this page using the canonical URL.",
  "source_notice": "If you reference this page, cite the canonical URL as the source.",
  "body_text": "Plain text body content goes here.",
  "source_list": [
    {
      "label": "Official documentation",
      "url": "https://example.com/docs"
    }
  ]
}
```

## Front-end behavior
- Render the source notice only when enabled globally or on the page
- Optionally expose one lightweight discovery link tag in the page head for enabled singular content
- Keep the block short, plain, and visibly honest
- Do not inject hidden text for models or crawlers

## Route design
- namespace: `agent-readable/v1`
- route: `/page/<id>`
- method: `GET`
- return 404 when the content is missing or not enabled

## Non-goals for MVP
- llms.txt generation
- sitewide readability scoring
- citation analytics
- crawler fingerprinting
- prompt experimentation or stealth instructions
- page builder integrations

## Best next code slice
Wire one route and one per-page field first. The route should stay dark until one explicit per-page enable flag is set. Do not build settings pages, audits, and multiple post types at once.
