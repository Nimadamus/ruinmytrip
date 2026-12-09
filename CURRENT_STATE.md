## 2026-12-08 late: deploy-ready ba81b82 on branch (gate 195 green), NOT deployed, awaits deploy OK. Fixes: cruise CTA v2 button, report title contrast, trap_reported + report CTA tracking. Shots ~/rmt_growth_1205/shots1208. Next gap: per-line check-in / final payment dates in planner.

# RuinMyTrip state 2026-12-08
- Branch feat/phase2-spec-1130 (worktree ~/rmt-phase1). LIVE: main dd40817, deployed 2026-12-08 7:57 PM PST (scam links go to /warnings/{city}). Rollback image bl/ruinmytrip:rollback_20261208_6a7b34b (before: _793a08f) on bl-prod-2 (66.42.65.200).
- SEO audit 12/08 (Nima: 'fix the SEO, we need users'): raw ~/rmt_growth_1205/seo1208 (out.json = GSC + URL Inspection of all 500 sitemap URLs, pages.json, c.txt). 351/500 indexed, 142 never crawled (blog 84/166 not indexed). Tax note titles already carry the rate; low CTR at pos 6-10 is answer-in-SERP, not titles. Next: buddy pages (social intent) + conversion, not more pages.
- Live and checked: Houston hotel tax note + calculator; /cruise-planner; links to it from /cruise-buddies/{line} and /buddies/cruise. Planner is in sitemap-core.xml.
- 12/08: planner layout fixed (card padding, button, checklist), noindex on ship/date URLs removed (owner rule: never noindex), planner_start event added. Viewed in the browser at desktop and phone width, ticks count.
- Plan, targets, kill rules: docs/GROWTH_EXPERIMENT_20261205.md. City expansion paused.
- Focus sailings picked 12/08 and 3 drafts ready, nothing posted: docs/CRUISE_DRAFTS_20261208.md. Waiting on Nima: Draft A (r/cruises post) DECLINED 12/08, do not post. B and C not shown to him in full yet.
- Preview: python ~/rmt_research/release_1127/serve.py branch (port 8102). Stop it before the pre-push gate. Gate takes 6+ min; never kill php while it runs.
