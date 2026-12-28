---
name: module-upgrade-sheet
description: Compare composer module versions between origin/main and origin/develop for a list of WRI sites in ~/Sites, update each site's tab in the module-upgrade Google Sheet (Live version = main, Version post-upgrade = develop), and report which modules changed on which sites. Can also run the testing recommendations against the local site and live, and report results as markdown. Use when asked to review module updates across WRI sites or refresh the upgrade-testing spreadsheet.
argument-hint: "<spreadsheet-url-or-id> <site> [<site> ...] e.g. https://docs.google.com/spreadsheets/d/<id>/edit wri-africa wri-brasil"
---

# Module upgrade sheet

Arguments: `$ARGUMENTS`

The arguments must contain:
- **Spreadsheet:** a Google Sheets URL or a bare spreadsheet ID. For a URL, the ID is the path segment after `/spreadsheets/d/`. Any argument that is a URL, or a long token that isn't a folder in `~/Sites`, is the spreadsheet.
- **Sites:** folder names under `~/Sites` (e.g. `wri-africa`), separated by commas or spaces.

If either is missing, ask for it before doing anything else. Don't use a spreadsheet ID from memory or from earlier conversations unless the user confirms it.

Scripts live in this skill's `scripts/` folder. Use a fresh directory in the session scratchpad as `<out>`. Run scripts with `php` (the Homebrew PHP that serves the sites is fine).

## 1. Diff the sites

```
php <skill>/scripts/diff_sites.php <out> <site> [<site> ...]
```

This fetches each repo, compares `composer.lock` on `origin/main` against `origin/develop`, and writes `<out>/<site>.json` and `<out>/submods.tsv`. It prints one line per changed package with the sites it changed on. Keep that output for the final report.

Note any site whose `origin/main` is much older than the others; its diff will be unusually large, so mention it in the report.

## 2. Update each site's tab

Load the Google Sheets tools and read the `anthropic-skills:google-workspace` skill (and its `references/sheets.md`) before writing.

Tab name = site name without `wri-`, capitalized (`wri-espanol` → `Espanol`). Exception: `wriflagship` (no hyphen) → `Flagship`. List the tabs with `get_spreadsheet` (fields `sheets.properties.title`). **Skip any site with no matching tab and say so**; never create tabs.

For each tab:

1. `get_values` on `<Tab>!B1:B<rowCount>` (column B only, to keep it small). Save the result verbatim to `<out>/<Tab>-names.json`.
2. Run:
   ```
   php <skill>/scripts/plan_tab.php <out> <site> <Tab> <out>/<Tab>-names.json
   ```
   It matches each row's `(machine_name)` to a composer package, mapping submodules to their parent project. It writes:
   - `<Tab>-de.json`: one `update_values` payload for columns D:E. Matched rows get Live version = main and Post-upgrade = develop, or "No Change" if the two match. Unmatched rows are `null`, so they stay as they are.
   - `<Tab>-new.json`: changed packages with no row in the tab, prefixed by a heading row.

   Review the "Unmatched rows" list it prints. Custom `wri_*` rows and packages no longer in composer are expected there. If a contrib module is missing because its name has no `(machine_name)`, add the machine name to that row's Name cell in the sheet (e.g. `Cloudflare (cloudflare)`) and rerun.
3. **Spot-check alignment before writing.** Read a few B cells at row numbers from the plan, e.g. the first and last rows of the D:E range and one in the middle. Confirm each name matches the module the plan assigned to that row.
4. Write the D:E values with `update_values`, using the range and values from `<Tab>-de.json`. The `updatedRows` in the response should equal the matched-row count the script printed.
5. Add the new rows with `append_values`, using the range and values in `<Tab>-new.json`. Append is used because it grows the grid when the tab is short on rows. Skip this step if there are no new rows.
6. Read back a few updated rows to verify.

## 3. Report

Keep it concise:
- Which tabs were updated, the matched and new row counts for each, and any tabs that were skipped.
- Caveats, such as a stale `main` branch, or `dev-*` versions that track a branch rather than a release.
- The list of updated modules from step 1, grouped as follows:
  - modules updated on every site
  - modules updated on some sites only
  - modules that changed on a single site
  - modules added or removed
- Note that `thinkshout/robo-drupal` and `thinkshout/drupal-integrations` are tooling packages and are left out of the sheet.
- The path to `<out>` for the raw per-site data.

## 4. Test the upgraded modules

Do this only when asked. Read columns A:J of the tab: F is "Testing recommendations", G "Pass/fail", H "Testing Notes". Test each row whose Post-upgrade (E) is a new version and whose F has an instruction.

**Use the local site in place of the `develop` multidev, and the live site in place of the `dev` multidev.** The local database is closer to live than `dev` is. So wherever F names `develop-<site>.pantheonsite.io`, use `https://web.<site>.localhost`; wherever it names `dev-<site>.pantheonsite.io`, compare against live. Live for `wriflagship` is `https://www.wri.org`; ask for any other site's live domain.

Before testing:
- Confirm the local checkout is on `develop` and its Drupal version matches develop's lock, and that `drush updb --simulate` and `drush config:status` show nothing pending.
- Note `max(wid)` from `watchdog` so new errors can be checked at the end.
- Log in with `drush uli` (the login path may be renamed, e.g. `/wri-login`). Log out first when switching users; a reset link returns 403 if someone is already logged in.

While testing:
- Compare anonymous front-end output with `curl` where that's enough (metatags, GTM, redirects, rendered classes). Use Chrome for admin and editor UI.
- Live admin can't be logged into: check admin-only behavior against config in `config/` instead, and say so.
- Undo any data you change locally (tags, focal points, access tokens) and report anything left behind.
- Don't write results to the sheet unless asked.

At the end, check `watchdog` for new errors since the baseline.

## 5. Test report

Give the results as a markdown document in a fenced `markdown` code block, so it can be copied as-is:
- Heading, date, what was compared (local `develop` URL vs live URL) and the local state checked above.
- A one-paragraph summary, including any new log errors.
- A table: Module(s) | Result | What was tested.
- **Not tested**: modules with no instruction in F, and those marked N/A or covered by VR tests.
- **Local changes left behind.**
