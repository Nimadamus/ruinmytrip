# RuinMyTrip state 2026-12-08
- Branch feat/phase2-spec-1130 (worktree ~/rmt-phase1). Production is main 793a08f; nothing on this branch is deployed.
- Staged: Houston hotel tax note + calculator; /cruise-planner; links to it from /cruise-buddies/{line} and /buddies/cruise.
- 12/08: planner layout fixed (card padding, button, checklist), noindex on ship/date URLs removed (owner rule: never noindex), planner_start event added. Viewed in the browser at desktop and phone width, ticks count.
- Plan, targets, kill rules: docs/GROWTH_EXPERIMENT_20261205.md. City expansion paused.
- Waiting on Nima: deploy OK, sitemap OK for the planner, 3 focus sailings, each post or invite.
- Preview: python ~/rmt_research/release_1127/serve.py branch (port 8102). Stop it before the pre-push gate. Gate takes 6+ min; never kill php while it runs.
