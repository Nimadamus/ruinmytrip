# First active community: niche choice and a 30 day experiment (2026-12-05)

Status: STRATEGY AND PREVIEW ONLY. Branch feat/phase2-spec-1130. Nothing deployed, nothing posted, no paid ads, no mass outreach. City expansion is paused.

## 1. Where we start (read this turn)

- Search Console, 90 days to 2026-12-05 (scripts/gsc_report.py, raw file ~/rmt_growth_1205/gsc90.json): 42 clicks, 10,043 impressions across 100 pages.
- Hotel tax notes: 36 pages, 2,430 impressions, 19 clicks. Real demand, but a one time utility: nobody has become a member from it.
- Travel buddy pages (country): 105 impressions, 6 clicks. Greece 79 impressions at position 9.8, Morocco 17 at 8.9.
- Cruise buddy pages (cruise line): 47 impressions, 3 clicks, positions 4 to 8 on most lines.
- Members: 1 genuine member at the 2026-11-07 baseline (docs/FIRST_100_USERS_20261107.md); 0 signups, 0 trap reports, 0 votes since Phase 1 (docs/PHASE2_SPEC_20261130.md, 11/30). Not re-read in this session.
- Everything above is tiny. No niche has proven demand on this site yet; the choice below rests on structure, plus these numbers as a tie breaker.

## 2. The three niches compared

| | Cruise passengers | Solo travelers | Major destination groups (Greece, Bangkok, Lisbon) |
|---|---|---|---|
| Natural unit | One ship, one sail day. Thousands of strangers on the same dates, a bounded room (the sailing page already exists). | Nobody shares a place or date by default. Needs matching on city and dates first. | A city or country, but across months, so overlap is rare until volume is high. |
| Demand shown here | 47 impressions, 3 clicks, good positions | None of its own | Greece 79 impressions, tax pages 2,430 (utility, not community) |
| Competition | Cruise Critic roll calls (one thread per sailing; the site says 2M+ members overall; a forum poster reported 17 members on a roll call two months out, another 455 on the busiest) and ship Facebook groups. Old format, weak tools. | Crowded: Tourlina (verified, women only), Going Solo app, Girls LOVE Travel on Facebook, plus Meetup and r/solotravel. Safety and verification burden is heavy. | Huge: every guide site and forum. |
| Density at small scale | 10 people on one sailing is a room | 10 people across the world is nothing | 10 people across 12 months is nothing |
| Where real people ask | Cruise Critic, r/cruise, ship and sailing Facebook groups, "who else is on the ship" threads | r/solotravel, women's groups | everywhere |
| Risk | Cruise lines' own apps; low volume per sailing early | Safety, women only expectations, dating overlap | None, but no wedge |

Recommendation: **cruise passengers, one sailing at a time.** It is the only niche where a handful of members already makes a useful room, where we already rank in the top eight, and where the incumbent format (roll calls) is the weak one. Solo travel is a trust and safety business with funded competitors; destination groups give no density. External member counts above come from search snippets of Cruise Critic's own pages and forums, not audited. NOT VERIFIED: any cruise passenger totals, Facebook group sizes, r/cruise or r/solotravel subscriber counts.

## 3. Useful before there is a community

Single player value first, community second:
1. **Cruise countdown planner (built, preview): /cruise-planner.** Ship and sail day in, a dated checklist out (days to go, five stages, 18 items), ticks saved in the browser, no account. It states no cruise line rule: every item is something to check, phrased true for every line. When the sailing has members it says how many and links to the room, so a visit to a useful tool ends at the community.
2. **Existing single player pieces to keep pointing at:** city scam sections and "before you book" lists (app/city_scams.php, database/scams), the tourist tax calculator, the trip checklist, the claims guide.
3. **Cruise buddy pages now link to the planner** (one line under the sailing search, preview).
4. Next build candidates, each needing sourced data and so not started: port day notes (official tender or dock status, all aboard rules per line, from line and port authority pages), and a gratuity and extras cost estimator from each line's published rates.

## 4. The 30 day experiment

**Question:** can a useful tool plus honest answers where cruisers already ask produce a first active sailing room?

**Scope:** cruise only. Pick 3 focus sailings or ships from members' own posts or from Nima's contacts (a sailing within 60 to 120 days, so the checklist is live). No other niche gets work.

**Weekly plan (everything posted or sent needs Nima's OK first, one item at a time):**
- Days 1 to 3: Nima OKs deploy of the planner. Claude confirms it in production and sets the funnel source tags (utm_source on every link).
- Week 1: Nima personally invites cruisers he knows (a short personal message each, written by Claude, sent by him; target 15 people). Cruise buddy pages and planner linked from the home and /buddies/cruise (internal links only).
- Weeks 1 to 4: Answer real cruise questions where they are asked (r/cruise, Cruise Critic, Facebook ship groups) with a full answer in the thread; the planner or sailing room link only where it directly answers the question and the group allows links. Claude drafts, Nima posts from his own accounts, at most 3 posts a week. No new accounts, no templates, no repeat posting.
- Week 3: add the first sourced port day notes for the focus sailings' ports, if sources are fetched.
- Weekly Monday read: funnel numbers from /admin/funnel and GSC, written to this file.

**Targets (targets, not forecasts; no conversion rate is known):**

| Measure | Day 14 | Day 30 |
|---|---|---|
| Planner starts from outside (ship + date entered, excluding staff and bots) | 40 | 120 |
| Signups (confirmed email, genuine) | 5 | 15 |
| Active members (posted or joined a sailing, or wrote a review or warning) | 3 | 8 |
| Sailings with 2 or more members | 0 | 2 |
| Day 7 return (a signup visits again on day 5 to 9) | not measured | 30% of signups |
| Day 30 retention of day 1 to 7 signups | not measured | 20% |

**Kill and change rules:**
- Day 14: fewer than 40 planner starts or fewer than 2 signups means the channel is wrong, not the target. Stop answering in the weakest of the three venues and redo the message, do not add venues.
- Day 30: fewer than 8 signups means do not scale; review which step lost people (planner start to sailing room, room to signup, signup to first post).
- A planner start with no room click for 20 or more visits in a row means the room link is not earning its place: change it before anything else.
- Anything that makes a measure move only through staff, test accounts or bot traffic is excluded (selfcheck tag, +rmtqa, traffic_shape).

**Measurement:** /admin/funnel by source, GSC for /cruise-planner and the cruise buddy pages, planner starts from the planner_start event (built 2026-12-08: once per session per ship and day, future sail days only, crawlers excluded by user agent).

## 4b. Revised 2026-12-08: organic search first

The experiment now runs through Google, not posts. Sitemap, canonicals and indexing directives stay as they are.

**Why a third of the sitemap is not indexed (GSC URL inspection, 500 URLs, 2026-12-08):** 351 indexed, 96 discovered not indexed,
46 unknown to Google, 7 crawled not indexed. Indexed and unindexed pages have the same median length, unique words and inlinks
(blog 531 vs 504 words, 11 vs 8 inlinks; /d 1007 vs 1065 words), so this is crawl rationing on a young, low authority site, not
thin pages. Most of the gap is templated ticket and fee notes. The fix is fewer near duplicate templates and more links and clicks
into the pages that already rank, not more pages.

**Where traffic is realistic (GSC queries, 90 days):** venue names on place pages already reach page one (esperit sants barcelona
98 impressions at 8.7, le rapido paris 44 at 9.0); travel to miami 71 at 8.7; US hotel tax notes at positions 3 to 14 with few
clicks; zanzibar travel tips 2,596 impressions at 6.3 with 0 clicks (snippet change needs Nima's OK, impressions may be bots).

**Done 2026-12-08 (branch, not deployed):**
1. /cruise-planner: 25 to 647 words of real content (every checklist stage readable without a form), title targets "cruise
   checklist", link in the sitewide footer (before: linked from 2 pages, unknown to Google).
2. Planner card on 21 cruise port city pages and the cruise notes (views/_cruise_cta.php), clicks tracked as
   cruise_planner_city / cruise_planner_blog.
3. City pages: the 150 word report form that repeated on every city moved to /report-a-trap?d=city; generic warning
   sentence replaced by the named sources that flagged it.

**Weekly targets.** Baseline = last 4 weeks (kpi_snapshot.py, 2026-11-11 to 2026-12-08): verified humans 15, 20, 16, 20;
from search 9, 10, 11, 13; signups 1, 0, 0, 2; Google clicks 3, 10, 8, 4 (last week has 2 blank GSC days); planner starts 0.

| Week ending | Verified humans | From search | Google clicks | Planner starts | Signups |
|---|---|---|---|---|---|
| Dec 15 | 22 | 14 | 10 | 3 | 1 |
| Dec 22 | 26 | 17 | 13 | 6 | 2 |
| Dec 29 | 30 | 20 | 16 | 10 | 2 |
| Jan 5 | 35 | 24 | 20 | 15 | 3 |

Read every Monday with scripts/kpi_snapshot.py and the planner_start count. Two weeks under target on clicks = change the
pages Google already shows (titles of unindexed or zero click pages, with Nima's OK), not add pages.

## 5. Waiting on Nima

1. Deploy of /cruise-planner and the buddy page link (production).
2. Each post or invitation: the sign off line and the text, one at a time.
3. Which 3 sailings or ships to focus on.
4. Adding the planner to the sitemap (SEO changes wait for his OK; it is not in the sitemap now).
