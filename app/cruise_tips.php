<?php
declare(strict_types=1);

/**
 * Cruise gratuity calculator (2026-12-10): /cruise-gratuities.
 *
 * Every rate below was read on the line's own US page on RMT_CRUISE_TIPS_READ, quoted in the source
 * comment beside it. A line whose page cannot be read is left out, never guessed.
 * Princess: the page body (20/19/18) wins over its older FAQ schema block (19/18/17).
 */
const RMT_CRUISE_TIPS_READ = '2026-12-10';
const RMT_CRUISE_TIPS = [
    'royal' => ['name' => 'Royal Caribbean',
        'tiers' => [['Any suite', 21.00], ['All other staterooms', 18.50]],
        'extra' => '18% is added to beverages and beverage packages, specialty dining and some other purchases.',
        'source' => 'https://www.royalcaribbean.com/faq/questions/onboard-service-gratuity-expense'],
    'carnival' => ['name' => 'Carnival',
        'tiers' => [['Suites', 19.00], ['Standard staterooms', 17.00]],
        'extra' => 'Charged for guests aged 2 and older. 20% is added to beverages, specialty dining and other paid food.',
        'source' => 'https://www.carnival.com/help'],
    'norwegian' => ['name' => 'Norwegian',
        'tiers' => [['The Haven and suites', 25.00], ['Club Balcony Suite and below', 20.00]],
        'extra' => 'For bookings made on or after 1 January 2023, guests aged 3 and older. 20% is added to beverage purchases. Hawaii sailings add 4.275% GET tax.',
        'source' => 'https://www.ncl.com/cruise-preparation'],
    'princess' => ['name' => 'Princess',
        'tiers' => [['Suites', 20.00], ['Mini suites, cabanas and Club Class', 19.00], ['All other staterooms', 18.00]],
        'extra' => 'You can change the amount on board before you disembark.',
        'source' => 'https://www.princess.com/faq/onboard-experience'],
    'holland' => ['name' => 'Holland America',
        'tiers' => [['Suites', 20.00], ['All other staterooms', 18.00]],
        'extra' => '20% is added to beverage purchases and bar retail, 18% to spa and salon services.',
        'source' => 'https://www.hollandamerica.com/en/us/plan-a-cruise/get-ready-for-your-cruise/faq/know-before-you-go'],
    'celebrity' => ['name' => 'Celebrity',
        'tiers' => [['The Retreat', 24.50], ['Concierge and AquaClass', 20.50], ['Inside, oceanview and veranda', 19.50]],
        'extra' => '20% is added to drink package prices.',
        'source' => 'https://www.celebritycruises.com/faqs/while-on-board'],
    'msc' => ['name' => 'MSC',
        'tiers' => [['MSC Yacht Club', 23.00], ['All other staterooms', 17.00]],
        'extra' => 'Caribbean, Alaska and USA sailings booked from 11 May 2026, guests aged 2 and older. Other regions and earlier bookings use different rates.',
        'source' => 'https://www.msccruisesusa.com/service-charges'],
    'disney' => ['name' => 'Disney',
        'tiers' => [['Concierge staterooms and suites', 27.25], ['All other staterooms', 16.00]],
        'extra' => 'A recommended amount per guest, infants and children included; adjust it at Guest Services on board. 18% is added to bar, beverage, adult dining and spa tabs.',
        'source' => 'https://disneycruise.disney.go.com/faq/onboard-services/gratuities/'],
];

/** Total for one stay: rate x guests x nights, in cents to avoid float drift. */
function rmt_tips_total(float $rate, int $guests, int $nights): float {
    return (int) round($rate * 100) * $guests * $nights / 100;
}

/** "$18.50" or "$18" style money. */
function rmt_tips_money(float $v): string {
    return '$' . (fmod($v, 1.0) === 0.0 ? number_format($v, 0) : number_format($v, 2));
}

/** Questions shown on the page and repeated word for word in its FAQPage data. Worked out from the table. */
function rmt_tips_faq(): array {
    $all = []; $std = [];
    foreach (RMT_CRUISE_TIPS as $l) {
        foreach ($l['tiers'] as $t) $all[] = $t[1];
        $std[$l['name']] = $l['tiers'][count($l['tiers']) - 1][1];
    }
    asort($std);
    $lo = array_key_first($std); $hi = array_key_last($std);
    $per = [];
    foreach ($std as $n => $r) $per[] = $n . ' ' . rmt_tips_money($r);
    return [
        ['How much are cruise gratuities per day?', 'Across the ' . count($std) . ' lines here the daily charge runs from ' . rmt_tips_money(min($all)) . ' to ' . rmt_tips_money(max($all)) . ' per guest, depending on the line and cabin. For a regular cabin: ' . implode(', ', $per) . '.'],
        ['What do gratuities come to for two people on a 7 night cruise?', 'In a regular cabin, from ' . rmt_tips_money(rmt_tips_total($std[$lo], 2, 7)) . ' on ' . $lo . ' to ' . rmt_tips_money(rmt_tips_total($std[$hi], 2, 7)) . ' on ' . $hi . '. That is the daily rate times two guests times seven nights.'],
        ['Is there also a gratuity on drinks and dining?', 'Often. Royal Caribbean and Disney state 18% on beverages, and Carnival, Norwegian, Holland America and Celebrity state 20% on beverages or drink packages. It is charged on top of the daily amount.'],
    ];
}

/** GET /cruise-gratuities */
function cruise_tips_page(array $a): void {
    // One select, "line-tier" (royal-1), so the cabin list always matches the line without script.
    [$line, $tier] = array_pad(explode('-', (string) input('cabin'), 2), 2, '0');
    $tier = (int) $tier;
    if (!isset(RMT_CRUISE_TIPS[$line]['tiers'][$tier])) { $line = ''; $tier = 0; }
    $guests = min(8, max(1, (int) (input('guests') ?: 2)));
    $nights = min(60, max(1, (int) (input('nights') ?: 7)));
    $result = null;
    if ($line !== '') {
        [$label, $rate] = RMT_CRUISE_TIPS[$line]['tiers'][$tier];
        $result = ['line' => RMT_CRUISE_TIPS[$line]['name'], 'tier' => $label, 'rate' => $rate,
            'total' => rmt_tips_total($rate, $guests, $nights)];
    }
    $meta = [
        'title' => 'Cruise gratuity calculator 2026: daily tips by cruise line | RuinMyTrip',
        'description' => 'What Royal Caribbean, Carnival, Norwegian, Princess, Holland America and Celebrity add per guest per day, from each line\'s own page, and the total for your cabin, guests and nights.',
        'canonical' => url('cruise-gratuities'),
        'jsonld' => rmt_tool_jsonld('cruise-gratuities', 'Cruise gratuity calculator', [
            'name' => 'Daily cruise gratuities by line and cabin',
            'description' => 'The daily gratuity or crew charge per guest on ' . count(RMT_CRUISE_TIPS) . ' cruise lines, by cabin type, in US dollars, each read on the line\'s own US page.',
            'dateModified' => RMT_CRUISE_TIPS_READ,
            'variableMeasured' => ['Cruise line', 'Cabin type', 'Gratuity per guest per day (USD)'],
        ], rmt_tips_faq()),
    ];
    if ((string) ($_SERVER['QUERY_STRING'] ?? '') !== '') $meta['robots'] = 'noindex, follow';
    view('cruise_tips', compact('line', 'tier', 'guests', 'nights', 'result'), $meta);
}
