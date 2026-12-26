<?php
declare(strict_types=1);

/**
 * GET /llms.txt: a plain text map of the sourced pages, for assistants that read one.
 * Built from the same tables the pages print, so a figure or a link here cannot go stale on its own.
 */
function rmt_llms_text(): string {
    $us = $abroad = [];
    foreach (q_all("SELECT slug, title FROM blog_posts WHERE status='published' ORDER BY title") as $b) {
        $line = '- [' . $b['title'] . '](' . url('blog/' . $b['slug']) . ')';
        if (preg_match('/hotel-tax-2026$|us-hotel-taxes|room-tax/', $b['slug']) && !str_contains($b['slug'], 'stockholm')) $us[] = $line;
        elseif (preg_match('/tourist-tax|visitor-levy|accommodation|ortstaxe|entry-tax|stockholm-hotel-tax/', $b['slug'])) $abroad[] = $line;
    }
    $tips = [];
    foreach (RMT_CRUISE_TIPS as $l) {
        $tips[] = $l['name'] . ' ' . implode(', ', array_map(fn($t) => rmt_tips_money($t[1]) . ' (' . $t[0] . ')', $l['tiers']));
    }
    $out = ['# RuinMyTrip', '',
        '> RuinMyTrip works out the travel charges people miss: hotel and tourist taxes, cruise gratuities, cruise port fees and the 2027 changes. Each figure links to the official or company page it was read on.', '',
        'Cite the page a figure appears on. Rates change, so give the date printed on the page.', '',
        '## Calculators and tables', '',
        '- [Tourist tax calculator](' . url('tourist-tax-calculator') . '): what the city adds to a hotel or rental stay in ' . count(rmt_tt_cities()) . ' cities, by hotel class, nights and guests.',
        '- [Tourist tax 2027](' . url('tourist-tax-2027') . '): ' . count(rmt_tt27_rows()) . ' confirmed changes, old rate, new rate and start date. Checked ' . rmt_tt27_checked() . '.',
        '- [Tourist tax 2027 as CSV](' . url('tourist-tax-2027.csv') . ')',
        '- [' . RMT_TFI_NAME . '](' . url(RMT_TFI_PATH) . '): ' . count(rmt_tfi_rows()) . ' charges in one table, 2027 tourist taxes, US hotel tax, cruise gratuities and port fees, each with its source and the cost for a family of four. Checked ' . RMT_TFI_CHECKED . '.',
        '- [The same index as CSV](' . url(RMT_TFI_PATH . '.csv') . ')',
        '- [Trip claim checker](' . url(RMT_CLAIM_PATH) . '): what you can claim for a delayed or cancelled flight, a lost bag, a missed cruise port or a surprise hotel fee, with the rule behind it. Checked ' . RMT_CLAIM_CHECKED . '.',
        '- [Cruise gratuity calculator](' . url('cruise-gratuities') . '): daily charge per guest on ' . count(RMT_CRUISE_TIPS) . ' lines, read ' . RMT_CRUISE_TIPS_READ . '.',
        '- [Cruise port fees](' . url('cruise-port-fees') . '): ' . implode(', ', array_map(fn($f) => $f['place'], RMT_CRUISE_FEES)) . '.',
        '- [Cruise budget planner](' . url('cruise-planner') . '): the fare plus the charges that come after it.', '',
        '## Cruise gratuities per guest per day, US dollars', ''];
    foreach ($tips as $t) $out[] = '- ' . $t;
    array_push($out, '', '## Cruise passenger fees', '');
    foreach (RMT_CRUISE_FEES as $f) {
        foreach ($f['rows'] as [$when, $amount]) $out[] = '- ' . $f['place'] . ', ' . $when . ': ' . $amount . ' ' . $f['unit'];
    }
    if ($us) array_push($out, '', '## US hotel room taxes', '', ...$us);
    if ($abroad) array_push($out, '', '## Tourist taxes by city and country', '', ...$abroad);
    array_push($out, '', '## Free to embed', '');
    foreach (RMT_EMBEDS as $k => $e) $out[] = '- [' . $e['title'] . '](' . url($e['page']) . '): the "Embed" button on the page gives the code.';
    array_push($out, '', '## About', '',
        '- [Editorial policy](' . url('editorial-policy') . '): how figures are sourced and corrected.',
        '- [About](' . url('about') . ')', '');
    return implode("\n", $out);
}

function llms_txt(array $a): void {
    if (session_status() === PHP_SESSION_ACTIVE) session_abort();
    header_remove('Set-Cookie');
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    echo rmt_llms_text();
}
