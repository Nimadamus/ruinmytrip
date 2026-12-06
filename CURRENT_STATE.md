# RuinMyTrip state 2026-12-05
- Branch feat/phase2-spec-1130, nothing deployed. Houston live in staging branch. City expansion paused.
- Staged: /cruise-planner, buddy page link. Not visually verified in browser.
- Plan + targets + kill rules: docs/GROWTH_EXPERIMENT_20261205.md
- Waiting on Nima: deploy OK, each post/invite, 3 focus sailings, sitemap OK.
- 12/05 late: pushed to origin (gate 195 green; the pre-push gate takes ~6 min, never kill php while it runs). Planner checked on desktop (ticks save, "1 of 18 done"). Mobile NOT visually verified (window would not shrink; iframe test hung on the single-thread preview server). Buddy page link present on /cruise-buddies/norwegian.
- Preview needs a router that serves static files (php -S -t public with a router that returns false for existing files); base URL expects port 8099.
