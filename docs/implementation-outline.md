# Minimal Implementation Outline

## Product goal
Give WordPress site owners a simple way to expose a cleaner agent-readable page view plus a built-in source notice that makes attribution preferences explicit.

## Lean first milestone
1. register one lightweight JSON endpoint for singular content
2. expose a small set of canonical fields only
3. add one optional source-notice block for the normal page render
4. keep per-page control simple with a small meta box or post settings section
5. stop before analytics, scoring, or multi-template automation

## MVP fields
- page_id
- post_type
- title
- summary
- canonical_url
- author_name
- publisher_name
- published_at
- updated_at
- language
- license
- citation_preferred_text
- source_notice
- body_text
- source_list

## First output surfaces
- frontend source-notice block near the footer or after the content
- JSON endpoint such as `/wp-json/agent-readable/v1/page/<id>`
- optional discovery link tag only if it stays lightweight

## First admin controls
Global settings:
- plugin enabled
- publisher name
- default license
- default source notice
- default endpoint exposure on singular posts/pages

Per-page settings:
- expose agent-readable output
- custom summary
- custom citation preferred text
- custom source notice
- optional source list

## Hard guardrails
- no hidden prompt stuffing
- no fake guarantees about AI citation behavior
- no frontend bloat beyond a small optional block
- no builder-specific integrations in this phase
- no analytics, scoring, audit, or llms.txt generation yet
- no production install path chosen yet

## Validation target for the next phase
Use one local WordPress sandbox and confirm:
1. the JSON endpoint returns the expected fields
2. the source-notice block renders cleanly on a normal post
3. the plugin stays compatible with a default theme and basic caching

## Short next step after this phase
Move the skeleton into a disposable WordPress plugin test sandbox and wire the JSON route plus one settings field end to end.
