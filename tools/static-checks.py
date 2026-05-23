#!/usr/bin/env python3
"""Static verification for Mention me pls - WP plugin.

These checks are intentionally lightweight so they can run in environments
without PHP or a WordPress test harness.
"""
from __future__ import annotations

import re
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
PLUGIN = ROOT / "mention-me-pls-wp.php"
README = ROOT / "README.md"
CHANGELOG = ROOT / "CHANGELOG.md"
CHECKLIST = ROOT / "docs" / "manual-test-checklist.md"
ROADMAP = ROOT / "docs" / "ai-visibility-roadmap.md"

plugin = PLUGIN.read_text(encoding="utf-8")
readme = README.read_text(encoding="utf-8")
changelog = CHANGELOG.read_text(encoding="utf-8")
checklist = CHECKLIST.read_text(encoding="utf-8")
roadmap = ROADMAP.read_text(encoding="utf-8")

checks: list[tuple[str, bool]] = []

checks.append(("plugin header version is 0.8.3", "Version: 0.8.3" in plugin))
checks.append(("internal version is 0.8.3", "private const VERSION = '0.8.3';" in plugin))
checks.append(("top-level admin sidebar page is registered", "add_menu_page" in plugin and "Mention me pls" in plugin))
checks.append(("settings submenu remains registered", "add_options_page" in plugin))
checks.append(("activation settings notice exists", "admin_notices" in plugin and "Open settings" in plugin and "set_transient" in plugin))
checks.append(("robots_txt filter is registered", "add_filter('robots_txt'" in plugin))
checks.append(("settings include AI bot policy mode", "ai_bot_policy_mode" in plugin))
checks.append(("settings include virtual robots append opt-in", "ai_bot_policy_apply_virtual" in plugin))
checks.append(("policy builder exists", "build_ai_bot_policy_robots_block" in plugin))
checks.append(("policy appender exists", "append_ai_bot_policy_to_robots_txt" in plugin))
checks.append(("existing robots detector exists", "get_existing_robots_txt_status" in plugin))
checks.append(("existing robots import preview exists", "build_ai_bot_policy_merged_preview" in plugin and "file_get_contents" in plugin))
checks.append(("does not write robots.txt files", "file_put_contents" not in plugin and "fopen(ABSPATH . 'robots.txt'" not in plugin))
checks.append(("preserve marker begin exists", "BEGIN Mention me pls AI Bot Policy" in plugin))
checks.append(("preserve marker end exists", "END Mention me pls AI Bot Policy" in plugin))
checks.append(("training bot GPTBot included", "GPTBot" in plugin))
checks.append(("training bot Google-Extended included", "Google-Extended" in plugin))
checks.append(("training bot CCBot included", "CCBot" in plugin))
checks.append(("search bot OAI-SearchBot included", "OAI-SearchBot" in plugin))
checks.append(("user fetch bot ChatGPT-User included", "ChatGPT-User" in plugin))
checks.append(("README documents AI Bot Policy Helper", "AI Bot Policy Helper" in readme))
checks.append(("README warns not overwrite physical robots", "does not overwrite" in readme.lower() and "robots.txt" in readme))
checks.append(("CHANGELOG has v0.8.3", "## 0.8.3" in changelog))
checks.append(("README documents sidebar location", "main WordPress admin sidebar" in readme and "Mention me pls" in readme))
checks.append(("manual checklist has sidebar test", "main WordPress admin sidebar shows **Mention me pls**" in checklist))
checks.append(("manual checklist has activation notice test", "activation notice with an **Open settings** link" in checklist))
checks.append(("manual checklist has robots policy tests", "AI Bot Policy Helper" in checklist and "robots.txt" in checklist))
checks.append(("roadmap marks v0.6.0 done", "v0.6.0" in roadmap and "completed" in roadmap.lower()))
checks.append(("agent.txt rewrite rule exists", "agent_readable_agent_txt" in plugin and "^agent\\.txt$" in plugin))
checks.append(("per-content agent.txt route exists", "/agent.txt" in plugin and "get_agent_txt_endpoint_url" in plugin))
checks.append(("visible agent link setting exists", "agent_link_position" in plugin and "build_visible_agent_link" in plugin))
checks.append(("README documents agent.txt", "/agent.txt" in readme and "Prefer agent.txt" in readme))
checks.append(("manual checklist has agent.txt tests", "agent.txt fast discovery" in checklist))

# Basic delimiter balance that ignores PHP tokenizer nuances but catches common generated-code mistakes.
pairs = [("(", ")"), ("[", "]"), ("{", "}")]
for opening, closing in pairs:
    checks.append((f"balanced {opening}{closing}", plugin.count(opening) == plugin.count(closing)))

failed = [name for name, ok in checks if not ok]
if failed:
    print("FAILED STATIC CHECKS:")
    for name in failed:
        print(f"- {name}")
    raise SystemExit(1)

print(f"All {len(checks)} static checks passed.")
