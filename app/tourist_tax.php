<?php
/**
 * Tourist tax calculator (2026-11-04). Search Console showed the 2026 tax notes were the pages Google
 * ranks best (position 6 to 7), so the calculator sits on one URL and sends readers to and from those
 * notes instead of competing with them.
 *
 * Each rate is the figure in the note named by 'note', which cites the city or tax office. Change a
 * rate here only when the note changes. tests/tourist_tax_test.php holds the notes' worked examples.
 *
 * A tier adds up whichever parts it has, for each paid night:
 *   pp    flat amount per person
 *   pct   percent of the room price, per room
 *   room  flat amount per room
 *   bands [minimum price per person, amount per person], highest band that fits
 * 'cap' is the most nights a city charges for.
 */

function rmt_tt_cities(): array {
    static $c = null;
    if ($c !== null) return $c;
    $one = static fn(array $t): array => ['' => ['label' => ''] + $t];
    $c = [
        'amsterdam' => ['name' => 'Amsterdam', 'cur' => 'EUR', 'dest' => 'amsterdam-netherlands', 'note' => 'amsterdam-tourist-tax-2026',
            'rate' => '12.5% of the room price', 'tiers' => $one(['pct' => 12.5]),
            'tip' => 'Worked out on the room price without VAT. Accommodation VAT in the Netherlands is 21% from 1 January 2026 (campsites stay at 9%), on top of this.'],
        'austin' => ['name' => 'Austin', 'cur' => 'USD', 'dest' => '', 'note' => 'austin-hotel-tax-2026',
            'rate' => '17% of the room price', 'tiers' => $one(['pct' => 17.0]),
            'tip' => '6% Texas state tax plus 11% City of Austin tax. Hotels outside the city limits apply their own city rate.'],
        'barcelona' => ['name' => 'Barcelona', 'cur' => 'EUR', 'dest' => 'barcelona-spain', 'note' => 'barcelona-tourist-tax-2026',
            'rate' => '8.40 to 12 euros per person per night, first 7 nights', 'cap' => 7, 'tiers' => [
                '5' => ['label' => 'Five star hotel', 'pp' => 12.0],
                '4' => ['label' => 'Four star hotel', 'pp' => 8.4],
                'rental' => ['label' => 'Tourist apartment', 'pp' => 9.5]],
            'tip' => 'Count only guests aged 17 and over: 16 and under do not pay. At most 7 nights per person are taxed. Regional rate plus the 5 euro city surcharge from 1 April 2026, rising to 6 euros from 1 April 2027. Other categories are not listed here yet.'],
        'berlin' => ['name' => 'Berlin', 'cur' => 'EUR', 'dest' => 'berlin-germany', 'note' => 'berlin-city-tax-2026',
            'rate' => '7.5% of the room price', 'tiers' => $one(['pct' => 7.5]),
            'tip' => 'Worked out on the net room price. Business stays pay it too.'],
        'boston' => ['name' => 'Boston', 'cur' => 'USD', 'dest' => 'boston-usa', 'note' => 'boston-hotel-tax-2026',
            'rate' => '14.95% of the room price', 'tiers' => $one(['pct' => 14.95]),
            'tip' => 'The 5.7% Massachusetts room occupancy excise, the 6.5% Boston local option and the 2.75% convention center financing fee.'],
        'budapest' => ['name' => 'Budapest', 'cur' => 'HUF', 'dest' => 'budapest-hungary', 'note' => 'budapest-tourism-tax-2026',
            'rate' => '4% of the room price in the centre', 'tiers' => $one(['pct' => 4.0]),
            'tip' => 'Worked out on the gross room price. District XVI charges a flat 400 forints per person per night instead.'],
        'buenos-aires' => ['name' => 'Buenos Aires', 'cur' => 'USD', 'dest' => 'buenos-aires-argentina', 'note' => 'buenos-aires-tourist-tax-2026',
            'rate' => '1.50 dollars per person per night', 'tiers' => $one(['pp' => 1.5]),
            'tip' => 'For foreign visitors over 12.'],
        'chicago' => ['name' => 'Chicago', 'cur' => 'USD', 'dest' => 'chicago-usa', 'note' => 'chicago-hotel-tax-2026',
            'rate' => 'about 17.4% to 18.9% of the room price', 'tiers' => [
                'std' => ['label' => 'Most hotels', 'pct' => 17.4],
                'tid' => ['label' => 'Downtown hotel with 100 rooms or more', 'pct' => 18.9]],
            'tip' => 'Six state, city, county and authority taxes, about 17.4% in all. Since 1 May 2026 big downtown hotels add a 1.5% district charge.'],
        'dubrovnik' => ['name' => 'Dubrovnik', 'cur' => 'EUR', 'dest' => 'dubrovnik-croatia', 'note' => 'dubrovnik-tourist-tax-2026',
            'rate' => '1.85 to 2.65 euros per person per night', 'tiers' => [
                'high' => ['label' => '1 April to 30 September', 'pp' => 2.65],
                'low' => ['label' => '1 October to 31 March', 'pp' => 1.85]],
            'tip' => ''],
        'denver' => ['name' => 'Denver', 'cur' => 'USD', 'dest' => '', 'note' => 'denver-hotel-tax-2026',
            'rate' => '14.75% or 15.75% of the room price', 'tiers' => [
                'small' => ['label' => 'Hotel under 50 rooms', 'pct' => 14.75],
                'large' => ['label' => 'Hotel with 50 rooms or more', 'pct' => 15.75]],
            'tip' => 'Stays of 30 consecutive days or more are generally not charged the city tax.'],
        'edinburgh' => ['name' => 'Edinburgh', 'cur' => 'GBP', 'dest' => 'edinburgh-scotland', 'note' => 'edinburgh-visitor-levy-2026',
            'rate' => '5% of the room price, first 5 nights', 'cap' => 5, 'tiers' => $one(['pct' => 5.0]),
            'tip' => 'For stays from 24 July 2026. Bookings made and at least partly paid before 1 October 2025 are exempt. Use the accommodation price before VAT, excluding meals and parking.'],
        'hong-kong' => ['name' => 'Hong Kong', 'cur' => 'HKD', 'dest' => 'hong-kong', 'note' => 'hong-kong-hotel-accommodation-tax-2026',
            'rate' => '3% of the room price', 'tiers' => $one(['pct' => 3.0]), 'tip' => ''],
        'honolulu' => ['name' => 'Honolulu', 'cur' => 'USD', 'dest' => 'honolulu-usa', 'note' => 'honolulu-hotel-tax-2026',
            'rate' => '18.712% of the room price', 'tiers' => $one(['pct' => 18.712]),
            'tip' => 'The 11% Hawaii accommodations tax (green fee included), the 3% Oahu county tax and 4.712% general excise pass on. Resort fees are usually taxed too.'],
        'houston' => ['name' => 'Houston', 'cur' => 'USD', 'dest' => '', 'note' => 'houston-hotel-tax-2026',
            'rate' => '17% of the room price', 'tiers' => $one(['pct' => 17.0]),
            'tip' => '6% Texas, 7% City of Houston, 2% Harris County and 2% sports authority tax. Stays of 30 consecutive days or more are not charged.'],
        'istanbul' => ['name' => 'Istanbul', 'cur' => 'TRY', 'dest' => 'istanbul-turkiye', 'note' => 'istanbul-accommodation-tax-2026',
            'rate' => '1% of the room price', 'tiers' => $one(['pct' => 1.0]),
            'tip' => 'The temporary 1% rate ends 31 December 2026. Check the rate for later stays before booking.'],
        'kyoto' => ['name' => 'Kyoto', 'cur' => 'JPY', 'dest' => 'kyoto-japan', 'note' => 'kyoto-lodging-tax-2026',
            'rate' => '200 to 10,000 yen per person per night', 'tiers' => $one(['bands' => [[0, 200], [6000, 400], [20000, 1000], [50000, 4000], [100000, 10000]]]),
            'tip' => ''],
        'las-vegas' => ['name' => 'Las Vegas', 'cur' => 'USD', 'dest' => 'las-vegas-usa', 'note' => 'las-vegas-room-tax-2026',
            'rate' => '13% to 13.38% of the room price', 'tiers' => [
                'corridor' => ['label' => 'Inside the Primary Gaming Corridor', 'pct' => 13.38],
                'other' => ['label' => 'Outside the corridor', 'pct' => 13.0]],
            'tip' => 'City of Las Vegas rates. Resort fees are a separate charge.'],
        'lisbon' => ['name' => 'Lisbon', 'cur' => 'EUR', 'dest' => 'lisbon-portugal', 'note' => 'lisbon-tourist-tax-2026',
            'rate' => '4 euros per person per night, first 7 nights', 'cap' => 7, 'tiers' => $one(['pp' => 4.0]),
            'tip' => 'Guests aged 13 and over.'],
        'los-angeles' => ['name' => 'Los Angeles', 'cur' => 'USD', 'dest' => 'los-angeles-usa', 'note' => 'los-angeles-hotel-tax-2026',
            'rate' => '14% to 16% of the room price', 'tiers' => [
                'small' => ['label' => 'Hotel under 50 rooms', 'pct' => 14.0],
                'large' => ['label' => 'Hotel with 50 rooms or more', 'pct' => 16.0]],
            'tip' => 'City of Los Angeles 14% transient occupancy tax; hotels with 50 or more rooms add a 2% Tourism Marketing District assessment.'],
        'maldives' => ['name' => 'Maldives', 'cur' => 'USD', 'dest' => 'maldives', 'note' => 'maldives-green-tax-2026',
            'rate' => '6 to 12 dollars per person per night', 'tiers' => [
                'resort' => ['label' => 'Resort', 'pp' => 12.0],
                'guesthouse' => ['label' => 'Hotel or guesthouse with up to 50 rooms on an inhabited island', 'pp' => 6.0]],
            'tip' => 'Exclude children under two at check-in. The reduced rate also covers hotels with at most 50 registered rooms on inhabited islands. TGST is separate.'],
        'mexico-city' => ['name' => 'Mexico City', 'cur' => 'MXN', 'dest' => 'mexico-city-mexico', 'note' => 'mexico-city-lodging-tax-2026',
            'rate' => '3.5% to 5% of the room price', 'tiers' => [
                'hotel' => ['label' => 'Hotel', 'pct' => 3.5],
                'platform' => ['label' => 'Apartment or house paid through a platform', 'pct' => 5.0]],
            'tip' => ''],
        'miami' => ['name' => 'Miami', 'cur' => 'USD', 'dest' => 'miami-usa', 'note' => 'miami-hotel-tax-2026',
            'rate' => '13% of the room price', 'tiers' => $one(['pct' => 13.0]),
            'tip' => 'City of Miami and most of Miami-Dade County. Miami Beach, Bal Harbour and Surfside follow different rules.'],
        'milan' => ['name' => 'Milan', 'cur' => 'EUR', 'dest' => 'milan-italy', 'note' => 'milan-tourist-tax-2026',
            'rate' => '3 to 12 euros per person per night', 'tiers' => [
                '5' => ['label' => 'Five star hotel', 'pp' => 12.0],
                '4' => ['label' => 'Four star hotel', 'pp' => 10.0],
                '3' => ['label' => 'Three star hotel', 'pp' => 7.0],
                '2' => ['label' => 'Two star hotel', 'pp' => 4.0],
                '1' => ['label' => 'One star hotel', 'pp' => 3.0],
                'rental' => ['label' => 'B&B, holiday apartment or short term rental', 'pp' => 9.5],
                'home' => ['label' => 'Holiday home', 'pp' => 7.0],
                'hostel' => ['label' => 'Youth hostel or open air site', 'pp' => 3.0]],
            'tip' => 'Rates from 1 April 2026.'],
        'naples' => ['name' => 'Naples', 'cur' => 'EUR', 'dest' => 'naples-italy', 'note' => 'naples-tourist-tax-2026',
            'rate' => '4 to 6 euros per person per night, first 14 nights', 'cap' => 14, 'tiers' => [
                '5' => ['label' => 'Five star hotel', 'pp' => 6.0],
                '4' => ['label' => 'Four star hotel', 'pp' => 6.0],
                '3' => ['label' => 'Three star hotel', 'pp' => 5.5],
                '2' => ['label' => 'Two star hotel', 'pp' => 4.5],
                '1' => ['label' => 'One star hotel', 'pp' => 4.0],
                'other' => ['label' => 'Other accommodation', 'pp' => 5.5],
                'rental' => ['label' => 'Short term rental', 'pp' => 6.0]],
            'tip' => 'Rates from 1 May 2026. Check the municipal table for earlier stays.'],
        'nashville' => ['name' => 'Nashville', 'cur' => 'USD', 'dest' => '', 'note' => 'nashville-hotel-tax-2026',
            'rate' => '16.75% of the room price plus 2.50 dollars per room per night', 'tiers' => $one(['pct' => 16.75, 'room' => 2.5]),
            'tip' => 'Hotels outside Davidson County follow their own county and city rates.'],
        'new-orleans' => ['name' => 'New Orleans', 'cur' => 'USD', 'dest' => 'new-orleans-usa', 'note' => 'new-orleans-hotel-tax-2026',
            'rate' => '15% or 17% of the room price plus 0.50 or 1 dollar per room per night', 'tiers' => [
                'mid' => ['label' => 'Hotel with 10 to 299 rooms', 'pct' => 15.0, 'room' => 0.5],
                'big' => ['label' => 'Hotel with 300 rooms or more', 'pct' => 15.0, 'room' => 1.0],
                'small' => ['label' => 'Guest house with 9 rooms or fewer', 'pct' => 17.0, 'room' => 0.5]],
            'tip' => 'The flat Hotel Occupancy Privilege Tax is per room, so a couple sharing pays it once.'],
        'new-york' => ['name' => 'New York City', 'cur' => 'USD', 'dest' => 'new-york-city-usa', 'note' => 'new-york-city-hotel-tax-2026',
            'rate' => '5.875% plus 3.50 dollars per room per night', 'tiers' => $one(['pct' => 5.875, 'room' => 3.5]),
            'tip' => 'City occupancy tax, the 2 dollar flat charge and the 1.50 dollar state unit fee, for rooms of 40 dollars or more. State and city sales tax come on top.'],
        'nice' => ['name' => 'Nice', 'cur' => 'EUR', 'dest' => 'nice-france', 'note' => 'nice-tourist-tax-2026',
            'rate' => '2.28 to 6.43 euros per person per night', 'tiers' => [
                'palace' => ['label' => 'Palace', 'pp' => 6.43],
                '5' => ['label' => 'Five star hotel', 'pp' => 4.69],
                '4' => ['label' => 'Four star hotel', 'pp' => 3.48],
                '3' => ['label' => 'Three star hotel', 'pp' => 2.28]],
            'tip' => 'Count adults only: guests under 18 do not pay. Unrated stays pay 6.70% of the price per person per night, up to 6.43 euros, and are not worked out here.'],
        'orlando' => ['name' => 'Orlando', 'cur' => 'USD', 'dest' => '', 'note' => 'orlando-hotel-tax-2026',
            'rate' => '12.5% of the room price', 'tiers' => $one(['pct' => 12.5]),
            'tip' => 'Orange County rates. Hotels sold as Orlando but in Osceola County set their own tourist tax, so check the address.'],
        'osaka' => ['name' => 'Osaka', 'cur' => 'JPY', 'dest' => 'osaka-japan', 'note' => 'osaka-accommodation-tax-2026',
            'rate' => '0 to 500 yen per person per night', 'tiers' => $one(['bands' => [[0, 0], [5000, 200], [15000, 400], [20000, 500]]]),
            'tip' => 'Charged separately from the room and paid at the property, even on prepaid bookings.'],
        'paris' => ['name' => 'Paris', 'cur' => 'EUR', 'dest' => 'paris-france', 'note' => 'paris-tourist-tax-2026',
            'rate' => '5.53 to 15.93 euros per adult per night', 'tiers' => [
                'palace' => ['label' => 'Palace', 'pp' => 15.93],
                '5' => ['label' => 'Five star hotel', 'pp' => 11.7],
                '4' => ['label' => 'Four star hotel', 'pp' => 8.45],
                '3' => ['label' => 'Three star hotel', 'pp' => 5.53]],
            'tip' => 'Count adults only. Unrated stays pay a percentage of the price per person and are not worked out here.'],
        'philadelphia' => ['name' => 'Philadelphia', 'cur' => 'USD', 'dest' => '', 'note' => 'philadelphia-hotel-tax-2026',
            'rate' => '15.5% of the room price', 'tiers' => $one(['pct' => 15.5]),
            'tip' => 'Some larger hotels also pass on a small improvement district levy, not counted here.'],
        'porto' => ['name' => 'Porto', 'cur' => 'EUR', 'dest' => 'porto-portugal', 'note' => 'porto-tourist-tax-2026',
            'rate' => '3 euros per person per night, first 7 nights', 'cap' => 7, 'tiers' => $one(['pp' => 3.0]),
            'tip' => 'Guests aged 12 or under do not pay.'],
        'prague' => ['name' => 'Prague', 'cur' => 'CZK', 'dest' => 'prague-czechia', 'note' => 'prague-accommodation-fee-2026',
            'rate' => '50 crowns per person per night', 'tiers' => $one(['pp' => 50.0]), 'tip' => ''],
        'reykjavik' => ['name' => 'Reykjavik', 'cur' => 'ISK', 'dest' => 'reykjavik-iceland', 'note' => 'reykjavik-accommodation-tax-2026',
            'rate' => '800 kronur per room per night', 'tiers' => $one(['room' => 800.0]),
            'tip' => 'Iceland lodging tax for hotels and guesthouses. Charged per room, not per person.'],
        'rome' => ['name' => 'Rome', 'cur' => 'EUR', 'dest' => 'rome-italy', 'note' => 'rome-tourist-tax-2026',
            'rate' => '3 to 10 euros per person per night, first 10 nights', 'cap' => 10, 'tiers' => [
                '5' => ['label' => 'Five star hotel', 'pp' => 10.0],
                '4' => ['label' => 'Four star hotel', 'pp' => 7.5],
                '3' => ['label' => 'Three star hotel', 'pp' => 6.0],
                '2' => ['label' => 'Two star hotel', 'pp' => 5.0],
                '1' => ['label' => 'One star hotel', 'pp' => 4.0],
                'rental' => ['label' => 'B&B or short let', 'pp' => 6.0],
                'hostel' => ['label' => 'Hostel', 'pp' => 3.5]],
            'tip' => 'Count only guests aged 10 and over: children under 10 do not pay. Youth hostel stays are exempt. Campsites pay 3 euros for the first 5 nights and are not worked out here.'],
        'san-diego' => ['name' => 'San Diego', 'cur' => 'USD', 'dest' => '', 'note' => 'san-diego-hotel-tax-2026',
            'rate' => '11.75% to 15.75% of the room price, by zone and hotel size', 'tiers' => [
                'z1' => ['label' => 'Zone nearest the Convention Center, under 70 rooms', 'pct' => 13.75],
                'z1l' => ['label' => 'Zone nearest the Convention Center, 70 rooms or more', 'pct' => 15.75],
                'z2' => ['label' => 'Middle zone, under 70 rooms', 'pct' => 12.75],
                'z2l' => ['label' => 'Middle zone, 70 rooms or more', 'pct' => 14.75],
                'z3' => ['label' => 'Outer zone, under 70 rooms', 'pct' => 11.75],
                'z3l' => ['label' => 'Outer zone, 70 rooms or more', 'pct' => 13.75]],
            'tip' => 'Larger hotels add a 2% district assessment, counted in the 70 rooms or more options. The city tax zone map sets the zone.'],
        'san-francisco' => ['name' => 'San Francisco', 'cur' => 'USD', 'dest' => 'san-francisco-usa', 'note' => 'san-francisco-hotel-tax-2026',
            'rate' => '14% of the room price', 'tiers' => $one(['pct' => 14.0]),
            'tip' => 'Hotels also pass on a Tourism Improvement District assessment of 2% to 2.25%, not counted here.'],
        'seattle' => ['name' => 'Seattle', 'cur' => 'USD', 'dest' => '', 'note' => 'seattle-hotel-tax-2026',
            'rate' => '15.7% of the room price', 'tiers' => $one(['pct' => 15.7]),
            'tip' => 'Washington State rate table for Seattle lodging, 1 October 2026 to 31 March 2027.'],
        'tokyo' => ['name' => 'Tokyo', 'cur' => 'JPY', 'dest' => 'tokyo-japan', 'note' => 'tokyo-accommodation-tax-2026',
            'rate' => '0 to 200 yen per person per night', 'tiers' => $one(['bands' => [[0, 0], [10000, 100], [15000, 200]]]),
            'tip' => 'From 1 April 2027 the nightly tax is 3% per person from ¥13,000. Drop the last two digits of the taxable price before multiplying by three.'],
        'vienna' => ['name' => 'Vienna', 'cur' => 'EUR', 'dest' => 'vienna-austria', 'note' => 'vienna-ortstaxe-2026',
            'rate' => '5% of the room price', 'tiers' => $one(['pct' => 5.0]),
            'tip' => 'Worked out on the net accommodation charge, from 1 July 2026. A rise to 8% is scheduled for 1 July 2027.'],
        'washington-dc' => ['name' => 'Washington DC', 'cur' => 'USD', 'dest' => 'washington-dc-usa', 'note' => 'washington-dc-hotel-tax-2026',
            'rate' => '15.95% of the room price', 'tiers' => $one(['pct' => 15.95]),
            'tip' => 'Transient lodging tax, kept at 15.95% through 30 September 2027 by the Hotel Surtax Amendment Act of 2025.'],
    ];
    return $c;
}

function rmt_tt_source(string $key): ?string {
    static $references;
    $references ??= json_decode(file_get_contents(BASE_PATH . '/database/editorial/tax_sources.json'), true);
    return $references[$key] ?? null;
}

function rmt_tt_key_for_dest(string $dest): ?string {
    if ($dest === '') return null;   // cities with a note but no destination page yet
    foreach (rmt_tt_cities() as $k => $c) {
        if ($c['dest'] === $dest) return (string) $k;
    }
    return null;
}

/** The next $n cities round the list, so every note gets the same number of links from its neighbours. */
function rmt_tt_neighbours(string $key, int $n): array {
    $all = array_values(rmt_tt_cities());
    $at = (int) array_search($key, array_keys(rmt_tt_cities()), true);
    $out = [];
    for ($i = 1; $i <= $n; $i++) $out[] = $all[($at + $i) % count($all)];
    return $out;
}

/** Which of the form's inputs a city's tiers need. */
function rmt_tt_needs(array $city): array {
    $n = ['people' => false, 'rooms' => false, 'price' => false, 'per_person_price' => false];
    foreach ($city['tiers'] as $t) {
        if (isset($t['pp']) || isset($t['bands'])) $n['people'] = true;
        if (isset($t['pct']) || isset($t['room'])) $n['rooms'] = true;
        if (isset($t['pct']) || isset($t['bands'])) $n['price'] = true;
        if (isset($t['bands'])) $n['per_person_price'] = true;
    }
    return $n;
}

/**
 * The tax on one stay. $price is per room per night for a percentage, per person per night for bands.
 * Returns total, the nights charged, the nights the stay asked for, and the amount per paid night.
 */
function rmt_tt_estimate(array $city, array $tier, int $nights, int $people, int $rooms, float $price): array {
    $paid = isset($city['cap']) ? min($nights, (int) $city['cap']) : $nights;
    $night = ($tier['pp'] ?? 0.0) * $people
           + ($tier['pct'] ?? 0.0) / 100 * $price * $rooms
           + ($tier['room'] ?? 0.0) * $rooms;
    if (isset($tier['bands'])) {
        $amount = 0;
        foreach ($tier['bands'] as [$min, $a]) {
            if ($price >= $min) $amount = $a;
        }
        $night += $amount * $people;
    }
    return ['total' => round($night * $paid, 2), 'paid_nights' => $paid, 'nights' => $nights, 'per_night' => round($night, 2)];
}

/** US hotel tax notes that open with a worked answer and the room tax form. San Francisco has its own wording in views/blog_show.php. */
const RMT_TT_US_QUOTE = ['austin', 'boston', 'chicago', 'denver', 'honolulu', 'houston', 'las-vegas', 'los-angeles', 'miami',
    'nashville', 'new-orleans', 'new-york', 'orlando', 'philadelphia', 'san-diego', 'seattle', 'washington-dc'];

/** @return ?array{key:string,city:array,tiers:array,rows:array} one night, one room, from the same rates the calculator uses */
function rmt_tt_us_quote(string $noteSlug): ?array {
    foreach (RMT_TT_US_QUOTE as $key) {
        $city = rmt_tt_cities()[$key];
        if ($city['note'] !== $noteSlug) continue;
        $tiers = array_filter($city['tiers'], static fn(array $t): bool => ($t['label'] ?? '') !== '');
        $rows = [];
        if ($tiers) {
            foreach ($tiers as $t) $rows[] = [$t['label'], rmt_tt_estimate($city, $t, 1, 1, 1, 300.0)['total'], 300.0];
        } else {
            foreach ([150.0, 200.0, 300.0] as $price) {
                $rows[] = ['$' . (int) $price . ' room', rmt_tt_estimate($city, reset($city['tiers']), 1, 1, 1, $price)['total'], $price];
            }
        }
        return ['key' => $key, 'city' => $city, 'tiers' => $tiers, 'rows' => $rows];
    }
    return null;
}

// Tokyo Tax Bureau, FAQ 27 to 29. Rate is per guest per night, regardless of booking date.
// https://www.tax.metro.tokyo.lg.jp/kazei/leisure/shuk/jigyousha/qa
function rmt_tt_tokyo_stay(string $arrival, int $nights, int $people, float $price): ?array {
    if (!preg_match('/^202[67]-[0-9]{2}-[0-9]{2}$/D', $arrival) || $nights < 1 || $nights > 60
        || $people < 1 || $people > 20 || $price < 0 || floor($price) !== $price) return null;
    $utc = new DateTimeZone('UTC');
    $start = DateTimeImmutable::createFromFormat('!Y-m-d', $arrival, $utc);
    if (!$start || $start->format('Y-m-d') !== $arrival
        || $start->modify("+$nights days")->format('Y-m-d') > '2028-01-01') return null;
    $change = new DateTimeImmutable('2027-04-01', $utc);
    $early = min($nights, max(0, (int) $start->diff($change)->format('%r%a')));
    $late = $nights - $early;
    $city = rmt_tt_cities()['tokyo'];
    $old = rmt_tt_estimate($city, reset($city['tiers']), 1, 1, 1, $price)['total'];
    $new = $price < 13000 ? 0 : intdiv((int) $price, 100) * 3;
    $parts = [];
    foreach ([[$early, $old], [$late, $new]] as [$n, $amount]) {
        if ($n) $parts[] = $n . ($n === 1 ? ' night' : ' nights') . ' at ' . rmt_tt_money($amount, 'JPY') . ' per guest';
    }
    return ['total' => ($early * $old + $late * $new) * $people,
            'detail' => 'Arrival ' . $arrival . ' · ' . $people . ($people === 1 ? ' guest' : ' guests') . ' · ' . implode(' + ', $parts)];
}

// Vienna MA 6 counts the night of June 30 at the earlier rate.
// https://www.wien.gv.at/pdf/ma06/ortstaxe-faq.pdf
function rmt_tt_vienna_stay(string $arrival, int $nights, int $rooms, float $price): ?array {
    if (!preg_match('/^202[67]-[0-9]{2}-[0-9]{2}$/D', $arrival) || $nights < 1 || $nights > 60) return null;
    $utc = new DateTimeZone('UTC');
    $start = DateTimeImmutable::createFromFormat('!Y-m-d', $arrival, $utc);
    if (!$start || $start->format('Y-m-d') !== $arrival || $arrival < '2026-07-01') return null;
    if ($start->modify("+$nights days")->format('Y-m-d') > '2028-01-01') return null;
    $change = new DateTimeImmutable('2027-07-01', $utc);
    $early = min($nights, max(0, (int) $start->diff($change)->format('%r%a')));
    $late = $nights - $early;
    $city = rmt_tt_cities()['vienna'];
    $first = reset($city['tiers'])['pct'];
    $second = RMT_TT_COMPARE_2027['vienna']['tier']['pct'];
    $parts = [];
    foreach ([[$early, $first], [$late, $second]] as [$n, $pct]) {
        if ($n) $parts[] = $n . ($n === 1 ? ' night' : ' nights') . ' at ' . $pct . '%';
    }
    return ['total' => round($rooms * $price * ($early * $first + $late * $second) / 100, 2),
            'detail' => 'Arrival ' . $arrival . ' · ' . implode(' + ', $parts)];
}

// Compare identical stays entirely within each year. Never infer a rate for a mixed stay.
function rmt_tt_amsterdam_comparison(string $key, int $nights, int $rooms, float $price): ?array {
    if ($key !== 'amsterdam') return null;
    $city = rmt_tt_cities()[$key];
    $tier = RMT_TT_COMPARE_2027[$key]['tier'];
    $next = rmt_tt_estimate($city, $tier, $nights, 1, $rooms, $price);
    return ['pct' => $tier['pct'], 'total' => $next['total']];
}

function rmt_tt_money(float $v, string $cur): string {
    $whole = in_array($cur, ['JPY', 'ISK', 'HUF', 'CZK', 'NOK'], true);
    $n = number_format($v, $whole ? 0 : 2);
    $sym = ['EUR' => '€', 'USD' => '$', 'GBP' => '£', 'JPY' => '¥'][$cur] ?? null;
    return $sym !== null ? $sym . $n : $n . ' ' . $cur;
}

function rmt_tt_faq(): array {
    return [
        ['What is a tourist tax?', 'A charge a city or country adds to an overnight stay, on top of the room. It can be a flat amount per person, a percentage of the room price, or a band set by hotel category or room price.'],
        ['Is the tourist tax included in my hotel price?', 'Often not. Many hotels collect it at the property when you check out, even on prepaid bookings, so read the tax line on your booking before you travel.'],
        ['Which city has the highest tourist tax in Europe?', 'Amsterdam charges 12.5% of the room price in 2026, and VAT comes on top. On a flat rate, a Paris palace hotel charges 15.93 euros per adult per night.'],
        ['Do children pay tourist tax?', 'It depends on the city. Lisbon charges guests aged 13 and over, Porto exempts guests aged 12 or under, Rome exempts children under 10, Barcelona exempts guests aged 16 or under, and Paris and Nice charge adults. Each city note lists what the source says.'],
    ];
}

/**
 * One trip priced in every euro city (2026-11-09): 2 adults, 1 room, 4 nights, 200 euros a night
 * before VAT, four star where a city prices by category (Dubrovnik: high season). Worked out live
 * from rmt_tt_cities(), so the table can never disagree with the calculator or the notes.
 *
 * The 2027 column is filled only where a 2027 change is published or formally proposed, with its
 * status stated; everything else shows "no change in our notes", never a guess.
 */
const RMT_TT_COMPARE_TIER = ['barcelona' => '4', 'milan' => '4', 'naples' => '4', 'nice' => '4', 'paris' => '4', 'rome' => '4', 'dubrovnik' => 'high'];
const RMT_TT_COMPARE_2027 = [
    'amsterdam' => ['tier' => ['pct' => 16.0],
        'status' => 'Approved: city council passed 16% from 2027 in the 2027 budget on 12 November 2026'],
    'barcelona' => ['tier' => ['pp' => 9.4],
        'status' => 'Estimate using the Catalan schedule from 1 April 2027. The Spanish table lists a different four-star surcharge. Confirm with your hotel.'],
    'vienna' => ['tier' => ['pct' => 8.0],
        'status' => 'Scheduled: rises from 5% to 8% on 1 July 2027'],
];

/** @return list<array{key:string,name:string,note:string,now:float,next:?float,status:string}> highest first */
function rmt_tt_compare(int $nights = 4, int $people = 2, float $price = 200.0): array {
    $rows = [];
    foreach (rmt_tt_cities() as $k => $c) {
        if ($c['cur'] !== 'EUR') continue;
        $tk = RMT_TT_COMPARE_TIER[$k] ?? (string) array_key_first($c['tiers']);
        if (!isset($c['tiers'][$tk])) continue;
        $now = rmt_tt_estimate($c, $c['tiers'][$tk], $nights, $people, 1, $price)['total'];
        $next = null; $status = 'No 2027 change in our notes';
        if (isset(RMT_TT_COMPARE_2027[$k])) {
            $x = RMT_TT_COMPARE_2027[$k];
            $next = rmt_tt_estimate($c, ['label' => ''] + $x['tier'], $nights, $people, 1, $price)['total'];
            $status = $x['status'];
        }
        $rows[] = ['key' => $k, 'name' => $c['name'], 'note' => $c['note'], 'now' => (float) $now, 'next' => $next, 'status' => $status];
    }
    usort($rows, static fn(array $a, array $b): int => $b['now'] <=> $a['now'] ?: strcmp($a['name'], $b['name']));
    return $rows;
}
