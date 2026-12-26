<?php
declare(strict_types=1);

/**
 * Cruise port fees (2026-12-10): /cruise-port-fees.
 *
 * Charges a government puts on cruise passengers that lines add to the onboard account or collect at
 * the terminal. Every amount was read on RMT_CRUISE_FEES_READ on the page in 'source':
 * Greece, Dominican Republic: MSC's destination fees page (it states the authorities set them);
 * Iceland: island.is VAT in tourism guide 1.5 (ISK 1.600), MSC says the same for 2026 and 2027;
 * Japan: japan.travel (JNTO) 3,000 yen, NTA rate from 1 July 2026; under 2 exempt per MSC;
 * Barcelona: ATC tariff table, CR1 4,00 / CR2 6,00 plus city surcharge 5,00 (1 Apr 2026 to 31 Mar 2027).
 * Barcelona 2027 to 2030 short stop totals: ajuntament.barcelona.cat/premsa/2026/12/23/saprova-definitivament-la-modificacio-de-les-ordenances-fiscals-de-2027/
 *   (table image: surcharge 5/12/16/20/24, total 11/18/22/26/30); April 2027 start: the 2026-09-25 press release.
 * Amsterdam (read 2026-12-18): amsterdam.nl belastingtarieven 2026 (dagtoeristenbelasting 15,- per passagier)
 * and 2027 (15,50 per passagier per dag); amsterdam.nl/toeristenbelastingen: the ship operator owes it for
 * cruise passengers on a transit stop.
 * A place whose official page cannot be read is left out, never guessed (Venice: cda.ve.it lists 2027
 * dates but no 2027 amount as of 2026-12-18).
 */
const RMT_CRUISE_FEES_READ = '2026-12-10';
const RMT_CRUISE_FEES = [
    'greece' => ['place' => 'Greece',
        'rows' => [
            ['Mykonos and Santorini, 1 June to 30 September', '€20'],
            ['Mykonos and Santorini, April, May and October', '€12'],
            ['Mykonos and Santorini, 1 November to 31 March', '€4'],
            ['Every other Greek port, 1 June to 30 September', '€5'],
            ['Every other Greek port, April, May and October', '€3'],
            ['Every other Greek port, 1 November to 31 March', '€1'],
        ],
        'unit' => 'per person, per port call',
        'note' => 'In force since 21 July 2025 for guests of any age, at ports of call and at the port where you leave the ship. MSC adds it to your onboard account the night after each Greek port and does not charge it if you stay on board.',
        'source' => 'https://www.msccruises.com/manage-booking/before-you-go/cruise-passenger-fee',
        'source_name' => 'MSC Cruises destination fees page'],
    'iceland' => ['place' => 'Iceland',
        'rows' => [['Infrastructure fee, international voyages', 'ISK 1,600']],
        'unit' => 'per passenger, for each started 24 hours in Icelandic ports',
        'note' => 'The ship pays it for everyone on board, whether or not you go ashore. MSC charges it to your onboard account after leaving Iceland and says the rate was cut from ISK 2,500 in 2025.',
        'source' => 'https://island.is/en/manuals/guidelines-on-vat-in-tourism/1-sale-of-accomodation-services',
        'source_name' => 'Iceland government tax guide, section 1.5'],
    'japan' => ['place' => 'Japan',
        'rows' => [['International Tourist Tax, each departure from Japan', '¥3,000']],
        'unit' => 'per person, per departure',
        'note' => 'Raised from ¥1,000 on 1 July 2026 and paid by visitors and Japanese nationals alike. Cruise lines collect it on board when the ship leaves Japan for another country; MSC exempts infants under 2.',
        'source' => 'https://www.japan.travel/en/plan/international-tourist-tax/',
        'source_name' => 'Japan National Tourism Organization'],
    'barcelona' => ['place' => 'Barcelona',
        'rows' => [
            ['Ship in port 12 hours or less: €6 Catalan tax plus €5 city surcharge', '€11'],
            ['The same short stop in 2027: €6 Catalan tax plus €12 city surcharge', '€18'],
            ['Ship in port more than 12 hours: €4 Catalan tax plus €5 city surcharge', '€9'],
        ],
        'unit' => 'per person, per day or part of a day',
        'note' => 'These rates run from 1 April 2026 to 31 March 2027. On 23 December 2026 the city council gave final approval to a higher surcharge for stops under 12 hours: €12 in 2027, €16 in 2028, €20 in 2029 and €24 in 2030, for totals of €18, €22, €26 and €30. The city said in September it expected the rise to start in April 2027. For longer stops the city surcharge goes to €6 on 1 April 2027. Read on the Barcelona City Council press pages on 23 December 2026.',
        'source' => 'https://atc.gencat.cat/ca/tributs/ieet/quota-tributaria/',
        'source_name' => 'Catalan Tax Agency tariff table'],
    'dominican' => ['place' => 'Dominican Republic (La Romana)',
        'rows' => [
            ['Starting your cruise there: exit fee', 'US$30'],
            ['Ending your cruise there: tourist card', 'US$10'],
        ],
        'unit' => 'per person',
        'note' => 'Dominican citizens, legal residents, holders of a valid Dominican visa and Brazilian nationals do not pay the tourist card. MSC Fly and Cruise guests using La Romana airport skip both fees only when they land on embarkation day and fly out on disembarkation day.',
        'source' => 'https://www.msccruises.com/manage-booking/before-you-go/cruise-passenger-fee',
        'source_name' => 'MSC Cruises destination fees page'],
    'amsterdam' => ['place' => 'Amsterdam',
        'rows' => [
            ['Ship stops in Amsterdam during the cruise, 2026', '€15'],
            ['Ship stops in Amsterdam during the cruise, from 1 January 2027', '€15.50'],
        ],
        'unit' => 'per passenger, per day',
        'note' => 'This is the city day tourist tax. The ship operator owes it to the city for passengers on a stop along the route, so check your booking for how your line passes it on. Read on the City of Amsterdam pages on 18 December 2026.',
        'source' => 'https://www.amsterdam.nl/belastingtarieven-2027',
        'source_name' => 'City of Amsterdam tax rates 2027'],
];

/** Questions shown on the page and repeated word for word in its FAQPage data. Taken from the table. */
function rmt_fees_faq(): array {
    $g = RMT_CRUISE_FEES['greece']['rows'];
    return [
        ['Which places charge cruise passengers a fee?', 'This page covers ' . implode(', ', array_map(fn($f) => $f['place'], array_slice(RMT_CRUISE_FEES, 0, -1))) . ' and ' . RMT_CRUISE_FEES[array_key_last(RMT_CRUISE_FEES)]['place'] . '. Other ports may charge too; we list a place only when its official or cruise line page could be read.'],
        ['How much is the cruise fee in Mykonos and Santorini?', $g[0][1] . ' per person per port call from 1 June to 30 September, ' . $g[1][1] . ' in April, May and October, and ' . $g[2][1] . ' from 1 November to 31 March.'],
        ['How much is the Barcelona cruise tax?', RMT_CRUISE_FEES['barcelona']['rows'][0][1] . ' per person when the ship stays 12 hours or less, and ' . RMT_CRUISE_FEES['barcelona']['rows'][2][1] . ' when it stays longer, per day or part of a day. The short stop total is set to rise to ' . RMT_CRUISE_FEES['barcelona']['rows'][1][1] . ' in 2027.'],
        ['How do I pay a cruise port fee?', 'Your line usually adds it to your onboard account, so it shows up on the last night, not in the fare.'],
    ];
}

/** GET /cruise-port-fees */
function cruise_fees_page(array $a): void {
    $meta = [
        'title' => 'Cruise port fees 2026: passenger taxes in Greece, Iceland, Japan and Barcelona | RuinMyTrip',
        'description' => 'What a cruise passenger pays per port in Mykonos, Santorini and the rest of Greece, Iceland, Japan, Barcelona, Amsterdam and La Romana, read from official pages, with when it lands on your onboard bill.',
        'canonical' => url('cruise-port-fees'),
        'jsonld' => rmt_tool_jsonld('cruise-port-fees', null, [
            'name' => 'Cruise passenger fees by port',
            'description' => 'Government and city charges on cruise passengers in ' . implode(', ', array_map(fn($f) => $f['place'], RMT_CRUISE_FEES)) . ', with the amount, when it applies and the source.',
            // Amsterdam was read later than the rest; Barcelona's 2027 vote later still (see the notes).
            'dateModified' => '2026-12-23',
            'variableMeasured' => ['Place', 'When it applies', 'Amount per passenger'],
        ], rmt_fees_faq()),
    ];
    view('cruise_fees', [], $meta);
}
