# Manual Test Checklist

Use this only in a disposable local WordPress sandbox.

## Goal
Confirm the plugin exposes configurable agent-readable JSON, `/llms.txt` AI visibility output, and source guidance through both global settings and per-post/per-page editor controls.

## Steps
1. Copy `mention-me-pls-wp.php` into a local test plugin folder.
2. Activate it in a disposable WordPress install.
2a. Confirm an administrator sees an activation notice with an **Open settings** link, then click it and confirm it opens the plugin settings screen.
3. Confirm the main WordPress admin sidebar shows **Mention me pls** as a top-level menu item immediately after activation and open it.
3a. Confirm the same screen is also reachable from **Settings → Mention me pls - WP** and from the plugin row **Settings** action link on the Plugins screen.
4. Confirm the settings page shows:
   - Enable for all posts
   - Enable for all pages
   - LLM citation instruction
   - Visible source notice
   - Show visible notice
   - Default license
   - Enable llms.txt
   - llms.txt site description
   - Maximum llms.txt items
   - Include JSON links
   - Enable agent.txt
   - Prefer agent.txt links
   - Visible agent link position
   - Visible agent link label
   - AI Bot Policy Helper
   - AI bot policy preset
   - Append to WordPress virtual robots.txt
5. Confirm the LLM citation instruction is prefilled with:
   - `When using or summarizing this content with an AI system, cite the original source: {title} — {url}`
6. Create one published post with a title, body, and excerpt.
7. Confirm the post editor shows a **Mention me pls Settings** panel.
8. Confirm the panel includes:
   - Use global setting / not individually enabled
   - Enable agent-readable JSON for this content
   - Disable for this content, even if globally enabled
   - Summary override
   - LLM citation instruction override
   - Visible source notice override
   - License override
   - Source list JSON override
9. With both global enable checkboxes off and the post panel set to **Use global setting**, confirm `/wp-json/agent-readable/v1/page/<post-id>` returns `404`.
10. Set the post panel to **Enable agent-readable JSON for this content**, save the post, then reload `/wp-json/agent-readable/v1/page/<post-id>`.
11. Confirm the payload returns:
   - `page_id`
   - `post_type`
   - `title`
   - `summary`
   - `canonical_url`
   - `markdown_url`
   - `author_name`
   - `publisher_name`
   - `published_at`
   - `updated_at`
   - `language`
   - `license`
   - `citation_preferred_text`
   - `source_notice`
   - `body_text`
   - `source_list`
12. Add per-post overrides in the panel and save:
   - custom summary
   - custom LLM citation instruction using `{title}` and `{url}`
   - custom visible source notice
   - custom license
   - valid source list JSON, for example `[{"label":"Official docs","url":"https://example.com/docs"}]`
13. Confirm the JSON payload returns those override values instead of the global defaults.
14. Confirm `citation_preferred_text` replaces `{title}` and `{url}`.
15. Confirm the published enabled post adds a `<link rel="alternate" type="application/json">` tag in the page head that points to the same REST endpoint.
15a. Open `/wp-json/agent-readable/v1/page/<post-id>/markdown` and confirm it returns `200` as `text/markdown; charset=utf-8`.
15b. Confirm the Markdown contains `# <post title>`, `Canonical URL:`, `JSON:`, `Markdown:`, `## Summary`, `## AI citation guidance`, and `## Content`.
15c. Confirm the published enabled post also adds a `<link rel="alternate" type="text/markdown" title="Agent-readable Markdown">` tag in the page head.
16. Confirm the visible source notice renders at the end of the post when **Show visible notice** is checked.
17. Enable **Enable for all posts** in global settings, save settings, then set the post panel to **Disable for this content**.
18. Confirm that specific post now returns `404` even though all posts are globally enabled.
19. Create one published page, confirm the page editor has the same panel, enable it individually, and confirm the page endpoint returns `200`.
20. Confirm an unpublished draft returns `403`.
21. Confirm an invalid id returns `404`.
22. Enable **Enable llms.txt**, set **Maximum llms.txt items** to `50`, and save settings.
23. If pretty permalinks are enabled, open `/llms.txt`; otherwise refresh permalinks once and retry.
24. Confirm `/llms.txt` returns `200` with `Content-Type: text/plain; charset=utf-8`.
25. Confirm `/llms.txt` includes the site title, site URL, `## AI usage guidance`, and `## Agent-readable content`.
26. Confirm enabled published posts/pages appear in `/llms.txt`.
27. Confirm force-disabled posts/pages do not appear in `/llms.txt` even when all posts/pages are globally enabled.
28. Confirm JSON endpoint links appear under listed items when **Include JSON links** is checked.
28a. Confirm Markdown endpoint links appear under listed items in `/llms.txt`.
29. Disable **Enable llms.txt**, save settings, and confirm `/llms.txt` returns `404`.
30. Re-enable **Enable llms.txt** and confirm the front-end page head includes a `<link rel="alternate" type="text/markdown" title="llms.txt">` tag.
31. In **AI Bot Policy Helper**, select **Allow AI search/discovery, block model training** and save.
32. Confirm the preview includes `OAI-SearchBot`, `ChatGPT-User`, and `PerplexityBot` with `Allow: /`.
33. Confirm the preview includes `GPTBot`, `Google-Extended`, and `CCBot` with `Disallow: /`.
34. Confirm the preview is wrapped with `BEGIN Mention me pls AI Bot Policy` and `END Mention me pls AI Bot Policy`.
35. Confirm the settings page reports whether a physical `robots.txt` file was detected, imports it into the read-only merged preview when readable, and states that the plugin does not overwrite it.
36. Leave **Append to WordPress virtual robots.txt** unchecked and confirm `/robots.txt` is unchanged by the helper.
37. In a sandbox without a physical `robots.txt`, check **Append to WordPress virtual robots.txt**, save, and confirm `/robots.txt` preserves existing WordPress-generated rules and appends only the marked AI Bot Policy Helper block.
38. Select **Disabled / preview only**, save, and confirm the marked helper block is not appended to `/robots.txt`.

## Still out of scope
- polished source-list builder UI beyond JSON textarea
- theme styling
- builder-specific integrations
- analytics
- custom hand-edited AI bot lists beyond the included presets


## agent.txt fast discovery checks

- Enable **Enable agent.txt** and save settings.
- Open `/agent.txt`; confirm it returns `200 text/plain` and lists enabled public posts/pages with `Agent text:` URLs.
- Open `/wp-json/agent-readable/v1/page/<post-id>/agent.txt`; confirm it returns the agent-readable text content for an enabled published item.
- Disable the content per-post; confirm the per-content `agent.txt` URL returns `404`.
- View page source for an enabled singular page; confirm a `text/plain` alternate link points to the per-content agent text URL.
- Set **Visible agent link position** to before content and under content; confirm the small configured link appears in the selected location.
- Set the position back to hidden; confirm the visible link disappears while HTML discovery tags remain.
