# RuinMyTrip state 2026-12-08
- Branch feat/phase2-spec-1130 (worktree ~/rmt-phase1). LIVE: main 6a7b34b, deployed 2026-12-08 about 7:05 PM PST. Rollback image bl/ruinmytrip:rollback_20261208_793a08f on bl-prod-2 (66.42.65.200).
- Live and checked: Houston hotel tax note + calculator; /cruise-planner; links to it from /cruise-buddies/{line} and /buddies/cruise. Planner is in sitemap-core.xml.
- 12/08: planner layout fixed (card padding, button, checklist), noindex on ship/date URLs removed (owner rule: never noindex), planner_start event added. Viewed in the browser at desktop and phone width, ticks count.
- Plan, targets, kill rules: docs/GROWTH_EXPERIMENT_20261205.md. City expansion paused.
- Focus sailings picked 12/08 and 3 drafts ready, nothing posted: docs/CRUISE_DRAFTS_20261208.md. Waiting on Nima: Draft A (r/cruises post) DECLINED 12/08, do not post. B and C not shown to him in full yet.
- Preview: python ~/rmt_research/release_1127/serve.py branch (port 8102). Stop it before the pre-push gate. Gate takes 6+ min; never kill php while it runs.
