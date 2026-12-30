# Roadmap

**Now: v0.1, then v0.2.** v0.1 is the free scope in SPEC §7 and every **v0.1** row of the parity table in SPEC §4. v0.2 is the second version, written from SPEC's former "later" list (SPEC §7 "Scope of v0.2" and flows F9 to F12). **v0.2 issues do not wait for a v0.1 release** (Mike, 2026-12-25): the planner fills this repo's queue with `ready` issues from SPEC.md for both versions; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order, v0.1:** Milestone 1: `Lifecycle` (requirement check, HPOS and block declarations), `Settings`, `ClosedDates`, `Calendar`, `Wording`, `Rules` with the store default, `Admin\ProductFields`, the screen with its settings form and "Check a date", the lab clock and the worked examples W1 to W15 (F1 without categories, F2, F8's screen). Milestone 2: `CategoryRules`, `Front\ProductLine`, `Front\Embed` (F1's categories, F3); §15 questions 5 and 8 are settled here. Milestone 3: `Cart\ItemData` in the classic and block cart and checkout (F4); §15 question 1. Milestone 4: `Order\Recorder` and `Order\Display` (F5, F6); §15 questions 2, 3, 4 and 6. Milestone 5: `Overdue`, the full status header, WP-CLI, diagnostics, the multisite and uninstall suites (F7, F8, §14). Question 7 is settled when the first issue is built.

**Build order, v0.2** (after the v0.1 milestones above; each needs the v0.1 component it extends):
- **Milestone 6:** `Admin\QuickEdit` (F12). It reuses F1's keys and checks and touches nothing else; §15 question 13 is settled here.
- **Milestone 7:** `TermRules`, then `Rules` lines 5a and 5b, the new `Status`, `Cli` and diagnostics lines (F9); §15 question 10 is settled here. Needs `CategoryRules`.
- **Milestone 8:** `Front\ArchiveLine` and the block's loop context, with the `auto_place_archive` setting (F11); §15 question 12 is settled here. Needs `Front\ProductLine` and `Front\Embed`.
- **Milestone 9:** `Cart\OrderLine` for the classic cart and checkout, then the blocks and their script, with the `show_order_line` setting (F10); §15 question 11 is settled here. Needs `Cart\ItemData` and `Order\Recorder` (the dates must match).
- **Milestone 10:** the v0.2 budgets, the large-fixture run and the upgrade checks (SPEC §10 and §12, "added in v0.2").

**Next:** feedback from the first users, then **v0.3** (SPEC §7 "Scope of v0.3": brand rules in F9, `TermRules` and `TermLookup`; §15 question 9 is answered; collection and visibility are not doing), then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).
