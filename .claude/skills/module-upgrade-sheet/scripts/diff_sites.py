#!/usr/bin/env python3
"""Diff composer.lock between origin/main and origin/develop for WRI sites.

Usage: diff_sites.py <outdir> <site> [<site> ...]
Sites are folder names under ~/Sites (e.g. wri-africa). Writes <outdir>/<site>.json
({package: [main_version, develop_version]}), <outdir>/submods.tsv, and prints a
cross-site summary of changed packages.
"""
import json, os, subprocess, sys
from pathlib import Path

SITES = Path.home() / "Sites"
PREFIXES = ("drupal/", "wri/", "thinkshout/")
# Not modules; omitted from the summary and sheet.
SKIP = {"drupal/core-recommended", "drupal/core-dev", "drupal/core-composer-scaffold"}


def lock_versions(repo, ref):
    raw = subprocess.run(["git", "-C", str(repo), "show", f"{ref}:composer.lock"],
                         capture_output=True, text=True, check=True).stdout
    out = {}
    for key in ("packages", "packages-dev"):
        for p in json.loads(raw).get(key, []):
            v = p["version"]
            if v.startswith("dev-"):
                v += f" ({p.get('source', {}).get('reference', '')[:7]})"
            out[p["name"]] = v
    return out


def main():
    outdir, sites = Path(sys.argv[1]), sys.argv[2:]
    outdir.mkdir(parents=True, exist_ok=True)
    summary, submods = {}, set()
    for site in sites:
        repo = SITES / site
        subprocess.run(["git", "-C", str(repo), "fetch", "-q", "origin"], check=True)
        a, b = lock_versions(repo, "origin/main"), lock_versions(repo, "origin/develop")
        both = {n: [a.get(n), b.get(n)] for n in set(a) | set(b)}
        (outdir / f"{site}.json").write_text(json.dumps(both, indent=0, sort_keys=True))
        for n, (x, y) in both.items():
            if x != y and n.startswith(PREFIXES) and n not in SKIP:
                summary.setdefault(n, []).append(f"{site.removeprefix('wri-')} {x or '-'} → {y or '-'}")
        # Map submodule machine names to their project, from the local checkout.
        for sub in ("web/modules/contrib", "web/themes/contrib"):
            base = repo / sub
            if base.is_dir():
                for info in base.rglob("*.info.yml"):
                    if "tests" not in info.parts:
                        project = info.relative_to(base).parts[0]
                        submods.add(f"{info.name[:-9]}\t{project}")
    (outdir / "submods.tsv").write_text("\n".join(sorted(submods)) + "\n")
    for n in sorted(summary):
        print(f"{n} | " + "; ".join(summary[n]))


if __name__ == "__main__":
    main()
