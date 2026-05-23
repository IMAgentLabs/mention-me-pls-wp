# Changelog

## 0.8.3

- Rename the plugin to **Mention me pls - WP** for public release.
- Update WordPress admin labels, plugin metadata, documentation, and validation checks for the new brand.

## 0.8.2

- Add a post-activation admin notice with an **Open settings** link so administrators can find the plugin controls immediately after activation.
- Keep the top-level **Mention me pls** sidebar menu, Settings submenu, and plugin row **Settings** link documented as the persistent settings entry points.

## 0.8.1

- Clarify that the primary settings location is the top-level **Mention me pls** sidebar menu.
- Expand the manual checklist to verify all visible settings controls, including `agent.txt` link options.

## 0.8.0

- Add `/agent.txt` as a fast site-wide text index for agent-readable content.
- Add per-content `GET /wp-json/agent-readable/v1/page/<post-id>/agent.txt` as a text-file alternative to JSON.
- Add settings to prefer agent.txt links and optionally show a small public agent-version link before content, under content, or hidden in discovery tags.
- Add `agent_txt_url` to JSON payloads and discovery tags for `/agent.txt` and per-content agent text files.

## 0.7.0

- Add a top-level **Mention me pls** WordPress admin sidebar menu so the settings page is easy to find after activation.
- Update the plugin row **Settings** action link to point directly to the top-level admin page.
- Document the sidebar location in the README and manual sandbox checklist.

## 0.6.0

- Add **AI Bot Policy Helper** settings with presets for allowing AI search/discovery while blocking model-training crawlers, allowing listed AI bots, or blocking listed AI bots.
- Add copyable `robots.txt` preview block with begin/end markers.
- Add optional opt-in append to WordPress virtual `robots.txt` through the `robots_txt` filter.
- Detect readable physical `robots.txt` files, import them into a read-only merged preview, and warn that they are not overwritten.
- Add static verification script for plugin structure and v0.6.0 behavior.

## 0.5.0

- Add `GET /wp-json/agent-readable/v1/page/<post-id>/markdown` for enabled public content.
- Add `markdown_url` to JSON payloads.
- Add Markdown endpoint links to `/llms.txt`.
- Add singular-page discovery link for agent-readable Markdown.
- Document Markdown output behavior and manual verification steps.

## 0.4.0

- Add AI visibility settings for `/llms.txt`.
- Generate a curated Markdown `/llms.txt` index from enabled published posts/pages.
- Add rewrite/query-var/template handling for the public `llms.txt` endpoint.
- Add site-wide `text/markdown` discovery link when `llms.txt` is enabled.
- Add AI visibility roadmap document for future Markdown endpoints, crawler policy, diagnostics, and structured facts.

## 0.3.0

- Add **Mention me pls Settings** meta box to post and page editors.
- Add per-content activation modes: inherit global, force enable, or force disable.
- Add per-content editor fields for summary, LLM citation instruction, visible source notice, license, and source-list JSON.
- Preserve global settings as defaults while allowing post/page overrides.

## 0.2.0

- Add **Settings → Mention me pls - WP** admin panel.
- Add global activation controls for all published posts and/or all published pages.
- Add editable, prefilled default LLM citation instruction and visible source notice text.
- Add placeholder replacement for `{title}`, `{url}`, `{site_name}`, and `{post_type}`.
- Keep per-content meta overrides working on top of global defaults.

## 0.1.5

- Package the MVP as a standalone WordPress plugin repository.
- Refine the plugin description for a production-style sandbox build.
- Replace PHP nullsafe datetime formatting with a compatibility helper.

## 0.1.4

- Add a lightweight JSON discovery link for enabled singular content.
- Extend the manual sandbox checklist for endpoint discovery.
