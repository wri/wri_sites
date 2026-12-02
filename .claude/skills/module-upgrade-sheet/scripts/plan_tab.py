#!/usr/bin/env python3
"""Build Sheets payloads for one site tab.

Usage: plan_tab.py <outdir> <site> <tab> <names.json>
names.json holds the get_values result for '<tab>!B1:B<n>' (the whole object or just
its "values" array). Writes <outdir>/<tab>-de.json (D:E update, null = leave cell) and
<outdir>/<tab>-new.json (rows to append), and prints a short report.
"""
import json, re, sys
from pathlib import Path

# Rows whose name has no "(machine_name)".
ALIASES = {
    "ai": "ai", "better passwords": "better_passwords", "cloudflare": "cloudflare",
    "pantheon advanced page cache": "pantheon_advanced_page_cache", "robotstxt": "robotstxt",
    "rename admin paths": "rename_admin_paths", "ai provider open ai": "ai_provider_openai",
    "ai image alt text": "ai_image_alt_text", "menu item extras": "menu_item_extras",
    "layout_custom_section_classes": "layout_custom_section_classes",
    "search api pantheon": "search_api_pantheon", "s3 file system": "s3fs",
}
PARENT_PREFIX = {"metatag_": "metatag", "schema_": "schema_metatag", "ctools_": "ctools",
                 "webform_": "webform"}
NEW_PREFIXES = ("drupal/", "wri/", "thinkshout/")
NEW_SKIP = {"drupal/core-recommended", "drupal/core-dev", "thinkshout/robo-drupal",
            "thinkshout/drupal-integrations", "thinkshout/distro_helper"}


def candidates(name, sub):
    found = re.findall(r"\(([a-z0-9_\-]+)\)", name)
    alias = ALIASES.get(name.strip().lower())
    for m in found + ([alias] if alias else []):
        if m.startswith("wri_") or m in ("ts_wrin",):
            return  # Custom code ships with wri_sites; leave these rows alone.
        yield "drupal/" + m
        for p in sorted(sub.get(m, ())):
            yield "drupal/" + p
        for pre, parent in PARENT_PREFIX.items():
            if m.startswith(pre):
                yield "drupal/" + parent


def main():
    outdir, site, tab, names_file = Path(sys.argv[1]), *sys.argv[2:5]
    versions = json.loads((outdir / f"{site}.json").read_text())
    sub = {}
    for line in (outdir / "submods.tsv").read_text().splitlines():
        if line:
            m, p = line.split("\t")
            sub.setdefault(m, set()).add(p)
    data = json.loads(Path(names_file).read_text())
    rows = data["values"] if isinstance(data, dict) else data
    if isinstance(data, dict) and "content" in data:
        rows = data["content"]["values"]
    names = [r[0] if r else "" for r in rows]
    last = max((i + 1 for i, n in enumerate(names) if n.strip()), default=0)

    cells, used, unmatched = {}, set(), []
    for i, name in enumerate(names):
        if not name.strip():
            continue
        pkg = next((c for c in candidates(name, sub) if c in versions), None)
        if not pkg:
            unmatched.append(name)
            continue
        used.add(pkg)
        a, b = versions[pkg]
        cells[i + 1] = [a or "Not installed", "No Change" if a == b else (b or "Removed")]
    first, end = min(cells), max(cells)
    de = {"range": f"{tab}!D{first}:E{end}",
          "values": [cells.get(r, [None, None]) for r in range(first, end + 1)]}
    new = [n for n, (a, b) in sorted(versions.items())
           if a != b and n.startswith(NEW_PREFIXES) and n not in NEW_SKIP and n not in used]
    new_rows = [["", "Added: changed in develop, not previously listed", "", "", ""]] + [
        ["", n, "", versions[n][0] or "Not installed", versions[n][1] or "Removed"] for n in new]
    (outdir / f"{tab}-de.json").write_text(json.dumps(de, separators=(",", ":")))
    (outdir / f"{tab}-new.json").write_text(json.dumps(
        {"range": f"{tab}!A1:E{last}", "values": new_rows}, separators=(",", ":")))
    changed = sum(1 for v in cells.values() if v[1] != "No Change")
    print(f"{tab}: last row {last}; {len(cells)} rows matched ({changed} changing); "
          f"{len(new)} new rows; D:E range {de['range']}")
    print("Unmatched rows (left untouched):", "; ".join(n for n in unmatched if not n.startswith(("WRI", "Name"))))


if __name__ == "__main__":
    main()
