# AI Visibility Implementation Plan

> **For Hermes:** Use the WordPress plugin development workflow and keep changes small, documented, and validated.

**Goal:** Turn Mention me pls - WP into a WordPress AI visibility layer that makes public content easier for LLMs and AI agents to discover, read, cite, and respect.

**Architecture:** Keep the existing opt-in model as the source of truth. Public, published posts/pages that pass `is_enabled_for_post()` feed JSON endpoints, `llms.txt`, future Markdown endpoints, and future diagnostics. Admin settings remain in one option array, with per-content meta taking precedence where relevant.

**Tech Stack:** WordPress plugin PHP, Settings API, REST API, rewrite/query vars/template redirect for text routes, Markdown/plain text output, JSON payloads, optional future robots.txt filter and JSON-LD.

---

## Phased Roadmap

### v0.4.0 — `llms.txt` MVP

**Objective:** Add a machine-readable Markdown overview at `/llms.txt` that lists the site's enabled public agent-readable content.

**Scope:**
- Add settings for `llms.txt` enablement, intro/description text, max included items, and whether to include JSON endpoint links.
- Serve `/llms.txt` as `text/plain; charset=utf-8` via rewrite rule + query var + template redirect.
- Generate Markdown with site title, site URL, description, citation/license guidance, and enabled public posts/pages.
- Include REST JSON links for each listed item when enabled.
- Add a `<link rel="alternate" type="text/markdown" href=".../llms.txt">` discovery link on the front-end.
- Update README, changelog, and manual test checklist.

**Acceptance criteria:**
- Visiting `/llms.txt` returns HTTP 200 plain text when enabled.
- It includes only published posts/pages that are agent-readable enabled via global setting or per-content override.
- Force-disabled content is excluded even if the post type is globally enabled.
- Settings sanitize all new fields.
- Existing JSON endpoint behavior remains unchanged.

### v0.5.0 — Markdown output

**Objective:** Provide clean Markdown versions of enabled posts/pages.

**Status:** Implemented in v0.5.0.

**Scope:**
- Add REST endpoint `/wp-json/agent-readable/v1/page/<id>/markdown`.
- Keep REST Markdown first to avoid rewrite conflicts.
- Include title, URL, metadata, summary, citation, license, sources, and cleaned body content.
- Add Markdown endpoint links to JSON payload and `/llms.txt`.

### v0.6.0 — AI bot policy helper

**Status:** Completed in v0.6.0.

**Objective:** Help site owners decide which AI crawlers to allow or block.

**Scope:**
- Add admin panel section with presets:
  - Allow AI search/discovery, block training.
  - Allow all known AI bots.
  - Block all known AI bots.
  - Generate suggested `robots.txt` snippets, not automatic destructive edits.
- Detect readable physical `robots.txt` files, import them into a read-only merged preview, and warn that the plugin does not overwrite them.
- Optionally append the generated block to WordPress virtual `robots.txt` through the `robots_txt` filter after explicit enablement.
- Distinguish OpenAI `OAI-SearchBot`/`ChatGPT-User` from `GPTBot`, Anthropic `Claude-SearchBot`/`Claude-User` from `ClaudeBot`, and Perplexity search crawlers.

### v0.7.0 — AI visibility diagnostics

**Objective:** Add a dashboard/checklist that scores each post/page for AI discoverability.

**Checks:**
- Published and indexable.
- Agent-readable JSON enabled.
- Included in `/llms.txt`.
- Summary present.
- Citation text present.
- License present.
- Source list present when relevant.
- Has recent modified date.
- Has internal links/source links.
- Optional schema/freshness hints present.

### v0.8.0 — Structured facts and schema

**Objective:** Improve answer-engine usefulness with explicit facts, FAQ, and schema.

**Scope:**
- Per-content key takeaways field.
- Optional FAQ JSON field.
- JSON-LD for Article/BlogPosting where safe and matching visible content.
- `last_reviewed` metadata.
- Add these fields to JSON and Markdown outputs.

---

## v0.4.0 Task Breakdown

### Task 1: Add llms settings defaults and sanitization

**Files:**
- Modify: `mention-me-pls-wp.php`

**Steps:**
1. Bump plugin header and class version to `0.4.0`.
2. Add defaults:
   - `enable_llms_txt` => `1`
   - `llms_site_description` => `''`
   - `llms_max_items` => `50`
   - `llms_include_json_links` => `1`
3. Sanitize booleans, textarea description, and bounded integer max items.
4. Add Settings API fields under a new “AI visibility” section.

### Task 2: Add `/llms.txt` route handling

**Files:**
- Modify: `mention-me-pls-wp.php`

**Steps:**
1. Register rewrite rule `^llms\.txt$` to query var `agent_readable_llms_txt=1`.
2. Register the query var.
3. On activation/deactivation flush rewrite rules.
4. Use `template_redirect` to serve the generated Markdown with content type `text/plain; charset=utf-8`.
5. Return 404 if disabled.

### Task 3: Generate llms.txt Markdown

**Files:**
- Modify: `mention-me-pls-wp.php`

**Steps:**
1. Query published `post` and `page` items up to `llms_max_items`.
2. Filter through `is_enabled_for_post()` to honor per-content force enable/disable.
3. Render Markdown:
   - `# Site Name`
   - optional blockquote description
   - site URL
   - citation guidance
   - license
   - `## Agent-readable content`
   - list of links with optional JSON endpoint links
   - `## Optional` with REST namespace/context links
4. Escape Markdown control characters enough to avoid broken lists.

### Task 4: Add discovery link and admin endpoint display

**Files:**
- Modify: `mention-me-pls-wp.php`

**Steps:**
1. Add a site-wide `<link rel="alternate" type="text/markdown" title="llms.txt" href=".../llms.txt" />` when enabled.
2. Show `/llms.txt` URL on settings page.

### Task 5: Docs and verification

**Files:**
- Modify: `README.md`
- Modify: `CHANGELOG.md`
- Modify: `docs/manual-test-checklist.md`

**Steps:**
1. Document what `/llms.txt` is and what it is not.
2. Add settings descriptions.
3. Add manual tests for enabled/disabled llms.txt, item inclusion/exclusion, and force-disable.
4. Run `git diff --check` and static PHP structure checks.
5. Commit and push.


## v0.5.0 Implementation Notes

- Markdown is served directly as `text/markdown; charset=utf-8` from the REST callback to avoid JSON-string encoding by the REST server.
- The endpoint reuses the same published/enabled/force-disable access rules as JSON output.
- Body content is cleaned from raw post content using `strip_shortcodes()` and `wp_strip_all_tags()` so the Markdown endpoint does not accidentally include the visible source notice injected by `the_content` filters.


## v0.6.0 Implementation Notes

- The helper defaults to the “Allow AI search/discovery, block model training” preset, but it does not write to disk.
- Physical `robots.txt` files are detected with `is_readable(ABSPATH . 'robots.txt')` and reported in the settings page.
- The plugin appends to WordPress virtual `robots.txt` only when `ai_bot_policy_apply_virtual` is enabled; existing output is preserved and the helper block is wrapped in begin/end markers.
- Included search/user-fetch agents: `OAI-SearchBot`, `ChatGPT-User`, `PerplexityBot`, `Claude-User`, `Claude-SearchBot`.
- Included training-oriented agents: `GPTBot`, `Google-Extended`, `CCBot`, `anthropic-ai`, `ClaudeBot`.
