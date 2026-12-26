<?php
declare(strict_types=1);

/**
 * The 2027 Hidden Travel Fees & Tourist Tax Index (2026-12-26): /2027-travel-fees-index, .csv, and the
 * /embed/travel-fees-2027 frame.
 *
 * One table over the rates the site already keeps, never a second copy of them:
 *   tax2027  rmt_tt27_rows() (database/tax2027/changes_2027.json) and the Tokyo change
 *   ushotel  rmt_tt_cities(), the US cities, with the official page re-read for each (RMT_TFI_US_SRC)
 *   cruise   RMT_CRUISE_TIPS
 *   port     RMT_CRUISE_FEES (amounts as numbers here; tests/fees_index_test.php holds them to the page's text)
 * Costs are compared in US dollars at the European Central Bank reference rates below, and always shown
 * as a comparison, never as a quote. A tax with no final 2027 rate is listed without a price.
 */
const RMT_TFI_PATH = '2027-travel-fees-index';
const RMT_TFI_CHECKED = '2026-12-26';
const RMT_TFI_NAME = 'The 2027 Hidden Travel Fees & Tourist Tax Index';
/** Units of each currency for one euro. */
const RMT_TFI_FX = ['EUR' => 1.0, 'USD' => 1.0695, 'JPY' => 173.21, 'GBP' => 0.83718, 'ISK' => 135.80, 'NOK' => 10.6640];
const RMT_TFI_FX_DATE = '2026-12-24';
const RMT_TFI_FX_SRC = 'https://www.ecb.europa.eu/stats/policy_and_exchange_rates/euro_reference_exchange_rates/html/index.en.html';
const RMT_TFI_TYPES = [
    'tax2027' => '2027 tourist tax change', 'ushotel' => 'US hotel tax',
    'cruise' => 'Cruise gratuity', 'port' => 'Cruise port fee',
];
const RMT_TFI_DEFAULT = ['nights' => 7, 'adults' => 2, 'kids' => 2, 'price' => 200];

/** The official page behind each US rate, read on RMT_TFI_CHECKED unless 'read' says otherwise. */
const RMT_TFI_US_SRC = [
    'austin' => ['City of Austin', 'https://www.austintexas.gov/page/hotel-occupancy-taxes'],
    'boston' => ['City of Boston budget office', 'https://content.boston.gov/departments/budget/fy26-local-revenue'],
    'chicago' => ['City of Chicago', 'https://www.chicago.gov/city/en/depts/fin/supp_info/revenue/tax_list/hotel_accommodationstax.html'],
    'denver' => ['City and County of Denver', 'https://www.denvergov.org/files/assets/public/v/1/finance/documents/treasury/tax-guides/taxguidetopic52_lodgerstax.pdf'],
    'honolulu' => ['Hawaii Department of Taxation', 'https://files.hawaii.gov/tax/legal/brochures/TAT_brochure-26.pdf'],
    'houston' => ['Texas Comptroller', 'https://comptroller.texas.gov/taxes/hotel/faq.php'],
    'las-vegas' => ['City of Las Vegas', 'https://files.lasvegasnevada.gov/business-licensing/RoomTaxPacket.pdf'],
    'los-angeles' => ['City of Los Angeles Office of Finance', 'https://finance.lacity.gov/sites/g/files/wph1721/files/2026-07/Transient%20Occupancy%20Tax%20Compliance%20Guide_%20Proposition%20TC_Revised%2007-16-2026.pdf'],
    'miami' => ['Miami-Dade County', 'https://miamidade.gov/global/service.page?Mduid_service=ser1499797928395868'],
    'nashville' => ['Metro Nashville', 'https://www.nashville.gov/departments/finance/news/increase-hotel-occupancy-tax-metropolitan-nashville-davidson-county'],
    'new-orleans' => ['City of New Orleans', 'https://nola.gov/sales-tax-rate/'],
    'new-york' => ['NYC Department of Finance', 'https://www.nyc.gov/site/finance/business/business-hotel-room-occupancy-tax.page'],
    'orlando' => ['Florida Department of Revenue', 'https://floridarevenue.com/Forms_library/current/dr15tdt.pdf'],
    'philadelphia' => ['City of Philadelphia', 'https://www.phila.gov/services/payments-assistance-taxes/taxes/business-taxes/business-taxes-by-type/hotel-tax/'],
    'san-diego' => ['City of San Diego', 'https://www.sandiego.gov/treasurer/taxesfees/tot'],
    'san-francisco' => ['San Francisco Treasurer', 'https://sftreasurer.org/business/taxes-fees/transient-occupancy-tax-tot'],
    'seattle' => ['Washington Department of Revenue', 'https://dor.wa.gov/sites/default/files/2026-11/Q127_Lodging-flyer.xlsx'],
    'washington-dc' => ['DC Office of Tax and Revenue', 'https://otr.cfo.dc.gov/release/notice-oct-1-2025-tax-changes'],
];

/** A second official page where the first does not carry the whole rate, by row id. */
const RMT_TFI_ALSO = [
    'new-york' => [['NYC sales tax page', 'https://www.nyc.gov/site/finance/business/business-nys-sales-tax.page'], ['New York State hotel bulletin', 'https://www.tax.ny.gov/pubs_and_bulls/tg_bulletins/st/hotel_and_motel_occupancy.htm']],
    'chicago' => [['Choose Chicago, 1.5% district charge', 'https://cdn.choosechicago.com/uploads/2026/04/Chicago_TID_Hotel_Education_Deck_Updated-4-23-26-compressed.pdf']],
    'los-angeles' => [['City Clerk, 2% district assessment', 'https://cityclerk.lacity.org/onlinedocs/2024/24-1456_misc_4-10-25.pdf']],
    'honolulu' => [['City and County of Honolulu', 'https://www.honolulu.gov/bfs/otat/']],
    'nashville' => [['Tennessee Department of Revenue', 'https://www.tn.gov/revenue/news/2024/12/3/important-notice--change-of-local-tax-rate--davidson-county.html']],
    'orlando' => [['Florida sales surtax table', 'https://floridarevenue.com/Forms_library/current/dr15dss_27.pdf']],
    'barcelona-short' => [['Barcelona City Council, 23 Dec 2026', 'https://ajuntament.barcelona.cat/premsa/2026/12/23/saprova-definitivament-la-modificacio-de-les-ordenances-fiscals-de-2027/'], ['Expected April start, 25 Sep 2026', 'https://ajuntament.barcelona.cat/premsa/2026/09/25/aprovat-inicialment-lincrement-fins-a-24e-del-recarrec-municipal-que-paguen-els-creueristes-de-curta-estada/']],
    'barcelona-long' => [['Barcelona surcharge ordinance', 'https://ajuntament.barcelona.cat/hisenda/sites/default/files/normativa/2026-02/2.2-ordenanca-recarrec-turistic.pdf']],
];

/** Port fees as numbers: [id, place, what, currency, [amounts], rate text, when, key of RMT_CRUISE_FEES, children 16 and under free]. */
const RMT_TFI_PORTS = [
    ['mykonos-santorini', 'Mykonos and Santorini', 'Greece', 'EUR', [4, 12, 20], '€4, €12 or €20 by season, per person per call', 'greece', false],
    ['greek-ports', 'Every other Greek port', 'Greece', 'EUR', [1, 3, 5], '€1, €3 or €5 by season, per person per call', 'greece', false],
    ['iceland', 'Iceland', 'each started 24 hours in port', 'ISK', [1600], 'ISK 1,600 per person for each started 24 hours', 'iceland', false],
    ['japan', 'Japan', 'each departure', 'JPY', [3000], '¥3,000 per person per departure', 'japan', false],
    ['barcelona-short', 'Barcelona, 12 hours or less', 'Spain', 'EUR', [11, 18], '€11 per person now, €18 in 2027', 'barcelona', true],
    ['barcelona-long', 'Barcelona, over 12 hours', 'Spain', 'EUR', [9, 10], '€9 per person per day now, €10 from 1 April 2027', 'barcelona', true],
    ['dominican', 'La Romana', 'Dominican Republic', 'USD', [10, 30], 'US$30 to start a cruise there, US$10 to end one', 'dominican', false],
    ['amsterdam-ship', 'Amsterdam, ship stop', 'Netherlands', 'EUR', [15.5], '€15.50 per passenger per day', 'amsterdam', false],
];

function rmt_tfi_usd(float $v, string $cur): float {
    return $v / RMT_TFI_FX[$cur] * RMT_TFI_FX['USD'];
}

/**
 * Every row, in the order the page first shows them.
 * 'opts' are the prices a traveler can meet for the row, in US dollars: pct of the room, pp per person,
 * room per room; once = charged once and not by night; cap = most nights charged; minpp = nothing is
 * due below this room price per person. 'kids' false = the children in the calculator pay nothing.
 * @return list<array>
 */
function rmt_tfi_rows(): array {
    static $rows = null;
    if ($rows !== null) return $rows;
    $rows = [];
    $day = static fn(string $d): string => date('j M Y', (int) strtotime($d));
    $cities = rmt_tt_cities();
    $free = ['barcelona' => true, 'catalonia' => true];

    foreach (rmt_tt27_rows() as $r) {
        $cap = $r['cap'];
        $o = ['pct' => (float) ($r['calc']['pct'] ?? 0), 'pp' => rmt_tfi_usd((float) ($r['calc']['pp'] ?? 0), $r['cur'])];
        if ($cap !== null) $o['cap'] = (int) $cap;
        $rows[] = ['id' => $r['key'], 'type' => 'tax2027', 'place' => $r['city'], 'sub' => $r['country'],
            'rate' => $r['rate_2027'], 'was' => $r['rate_2026'] !== '' ? 'Was ' . $r['rate_2026'] : 'New tax',
            'when' => $r['date'] !== '' ? 'From ' . $day($r['date']) : '2027, start date not announced',
            'sort' => $r['date'] !== '' ? $r['date'] : '2027-12-31', 'opts' => [$o], 'kids' => !isset($free[$r['key']]),
            'note' => $r['notes'], 'source' => $r['sources'][0]['url'], 'source_name' => $r['sources'][0]['publisher'],
            'more' => 'tourist-tax-2027#' . $r['key'], 'read' => rmt_tt27_checked()];
    }
    $rows[] = ['id' => 'tokyo', 'type' => 'tax2027', 'place' => 'Tokyo', 'sub' => 'Japan',
        'rate' => '3% of the room price, from ¥13,000 per person per night', 'was' => 'Was ¥100 or ¥200 per person per night',
        'when' => 'From 1 Apr 2027', 'sort' => '2027-04-01', 'opts' => [['pct' => 3.0, 'pp' => 0.0, 'minpp' => rmt_tfi_usd(13000, 'JPY')]], 'kids' => true,
        'note' => 'Nothing is due when the room works out under ¥13,000 per person per night, before tax.',
        'source' => 'https://www.tax.metro.tokyo.lg.jp/kazei/leisure/shuk/jigyousha/qa', 'source_name' => 'Tokyo Bureau of Taxation',
        'more' => 'tourist-tax-calculator?city=tokyo', 'read' => RMT_TFI_CHECKED];

    foreach (RMT_TFI_US_SRC as $key => [$name, $url]) {
        $c = $cities[$key];
        $o = [];
        foreach ($c['tiers'] as $t) $o[] = ['pct' => (float) ($t['pct'] ?? 0), 'pp' => 0.0, 'room' => (float) ($t['room'] ?? 0)];
        $rate = $c['rate'];
        $note = $c['tip'];
        if ($key === 'new-york') {
            // The calculator leaves sales tax off; a ranking that did would make New York look cheap.
            // 8.875% on hotel rooms: https://www.nyc.gov/site/finance/business/business-nys-sales-tax.page
            $o = [['pct' => 14.75, 'pp' => 0.0, 'room' => 3.5]];
            $rate = '14.75% of the room price plus 3.50 dollars per room per night';
            $note = '5.875% city hotel tax, 8.875% state and city sales tax, the 2 dollar city charge and the 1.50 dollar state unit fee, for rooms of 40 dollars or more.';
        }
        $rows[] = ['id' => $key, 'type' => 'ushotel', 'place' => $c['name'], 'sub' => 'United States', 'rate' => $rate, 'was' => '',
            'when' => 'In force', 'sort' => '2026-12-26', 'opts' => $o, 'kids' => true, 'note' => $note,
            'source' => $url, 'source_name' => $name, 'more' => 'blog/' . $c['note'],
            // The Treasurer's site refuses automated reading, so this one keeps the date its guide was written.
            'read' => $key === 'san-francisco' ? '2026-08-26' : RMT_TFI_CHECKED];
    }

    foreach (RMT_CRUISE_TIPS as $key => $l) {
        $o = array_map(static fn(array $t): array => ['pct' => 0.0, 'pp' => (float) $t[1]], $l['tiers']);
        $amounts = array_column($l['tiers'], 1);
        $rows[] = ['id' => $key, 'type' => 'cruise', 'place' => $l['name'], 'sub' => 'Cruise line',
            'rate' => rmt_tips_money(min($amounts)) . ' to ' . rmt_tips_money(max($amounts)) . ' per person per day, by cabin', 'was' => '',
            'when' => 'In force', 'sort' => '2026-12-10', 'opts' => $o, 'kids' => true, 'note' => $l['extra'],
            'source' => $l['source'], 'source_name' => $l['name'], 'more' => 'cruise-gratuities', 'read' => RMT_CRUISE_TIPS_READ];
    }

    foreach (RMT_TFI_PORTS as [$id, $place, $sub, $cur, $amounts, $rate, $key, $kidsFree]) {
        $f = RMT_CRUISE_FEES[$key];
        $new = in_array($id, ['barcelona-short', 'barcelona-long', 'amsterdam-ship'], true);
        $rows[] = ['id' => $id, 'type' => 'port', 'place' => $place, 'sub' => $sub, 'rate' => $rate,
            'was' => $id === 'amsterdam-ship' ? 'Was €15' : '',
            'when' => ['barcelona-short' => 'Rises in 2027', 'barcelona-long' => 'Rises 1 Apr 2027', 'amsterdam-ship' => 'From 1 Jan 2027'][$id] ?? 'In force',
            'sort' => ['barcelona-short' => '2027-04-01', 'barcelona-long' => '2027-04-01', 'amsterdam-ship' => '2027-01-01'][$id] ?? '2026-12-10',
            'opts' => array_map(static fn($a): array => ['pct' => 0.0, 'pp' => rmt_tfi_usd((float) $a, $cur), 'once' => 1], $amounts),
            'kids' => !$kidsFree, 'note' => $f['note'], 'source' => $f['source'], 'source_name' => $f['source_name'],
            'more' => 'cruise-port-fees#' . $key, 'read' => $key === 'barcelona' ? '2026-12-23' : ($key === 'amsterdam' ? '2026-12-18' : RMT_CRUISE_FEES_READ)];
    }
    foreach ($rows as &$r) $r['also'] = RMT_TFI_ALSO[$r['id']] ?? [];
    unset($r);
    return $rows;
}

/** What a row adds to the trip: [lowest, highest] in US dollars. public/assets/js/fees-index.js does the same sum. */
function rmt_tfi_cost(array $row, array $in): array {
    $people = $in['adults'] + ($row['kids'] ? $in['kids'] : 0);
    $all = [];
    foreach ($row['opts'] as $o) {
        $n = isset($o['once']) ? 1 : (isset($o['cap']) ? min($in['nights'], $o['cap']) : $in['nights']);
        $v = $n * ($o['pct'] / 100 * $in['price'] + $o['pp'] * $people + ($o['room'] ?? 0));
        if (isset($o['minpp']) && $in['price'] / ($in['adults'] + $in['kids']) < $o['minpp']) $v = 0.0;
        $all[] = $v;
    }
    return [min($all), max($all)];
}

/** '$224' or '$224 to $259', whole dollars. */
function rmt_tfi_range(array $c): string {
    [$a, $b] = [number_format(floor($c[0] + 0.5)), number_format(floor($c[1] + 0.5))];
    return $a === $b ? '$' . $a : '$' . $a . ' to $' . $b;
}

/** The four numbers from the address, kept inside the form's limits. */
function rmt_tfi_input(): array {
    $in = [];
    foreach (['nights' => [1, 30], 'adults' => [1, 6], 'kids' => [0, 6], 'price' => [1, 5000]] as $k => [$lo, $hi]) {
        $v = $_GET[$k] ?? null;
        $in[$k] = is_string($v) && preg_match('/^\d{1,5}$/', $v) ? min($hi, max($lo, (int) $v)) : RMT_TFI_DEFAULT[$k];
    }
    return $in;
}

function rmt_tfi_party(array $in): string {
    $n = static fn(int $c, string $one, string $many): string => $c . ' ' . ($c === 1 ? $one : $many);
    return $n($in['adults'], 'adult', 'adults') . ($in['kids'] ? ' and ' . $n($in['kids'], 'child', 'children') : '') . ', ' . $n($in['nights'], 'night', 'nights');
}

const RMT_TFI_SORTS = ['type' => '2027 first', 'high' => 'Highest cost first', 'low' => 'Lowest cost first', 'place' => 'Place, A to Z', 'date' => 'Start date'];

/** The rows with their cost, in the asked order. fees-index.js sorts the same way. */
function rmt_tfi_sorted(array $in, string $sort): array {
    $rows = [];
    foreach (rmt_tfi_rows() as $r) $rows[] = $r + ['cost' => rmt_tfi_cost($r, $in)];
    $types = array_flip(array_keys(RMT_TFI_TYPES));
    $high = static fn($a, $b) => [$b['cost'][1], $b['cost'][0], $a['place']] <=> [$a['cost'][1], $a['cost'][0], $b['place']];
    usort($rows, match ($sort) {
        'high' => $high,
        'low' => static fn($a, $b) => [$a['cost'][0], $a['cost'][1], $a['place']] <=> [$b['cost'][0], $b['cost'][1], $b['place']],
        'place' => static fn($a, $b) => $a['place'] <=> $b['place'],
        'date' => static fn($a, $b) => [$a['sort'], $a['place']] <=> [$b['sort'], $b['place']],
        default => static fn($a, $b) => $types[$a['type']] <=> $types[$b['type']] ?: $high($a, $b),
    });
    return $rows;
}

/** The two compared rows in one sentence. fees-index.js says the same. */
function rmt_tfi_say(array $a, array $b): string {
    if ($a['id'] === $b['id']) return 'Pick two different rows to compare them.';
    $x = (int) round($a['cost'][1]) - (int) round($b['cost'][1]);
    if ($x === 0) return $a['place'] . ' and ' . $b['place'] . ' come to the same amount at their highest rate.';
    [$hi, $lo] = $x > 0 ? [$a, $b] : [$b, $a];
    return $hi['place'] . ' adds $' . number_format(abs($x)) . ' more than ' . $lo['place'] . ', each at its highest rate.';
}

/** One line a writer can paste under a quote. */
function rmt_tfi_citation(): string {
    return 'RuinMyTrip, "' . RMT_TFI_NAME . '", checked ' . date('j F Y', (int) strtotime(RMT_TFI_CHECKED)) . ', ' . url(RMT_TFI_PATH);
}

/** @return list<array{0:string,1:string}> worked from the rows, so an answer cannot fall behind the table */
function rmt_tfi_faq(): array {
    $rows = rmt_tfi_rows();
    $of = static fn(string $t): array => array_values(array_filter($rows, static fn($r) => $r['type'] === $t));
    $us = $of('ushotel');
    usort($us, static fn($a, $b) => rmt_tfi_cost($b, RMT_TFI_DEFAULT)[1] <=> rmt_tfi_cost($a, RMT_TFI_DEFAULT)[1]);
    $new = array_column(array_filter($of('tax2027'), static fn($r) => $r['was'] === 'New tax'), 'place');
    $last = array_pop($new);
    $tips = $of('cruise');
    $lo = min(array_map(static fn($r) => rmt_tfi_cost($r, RMT_TFI_DEFAULT)[0], $tips));
    $hi = max(array_map(static fn($r) => rmt_tfi_cost($r, RMT_TFI_DEFAULT)[1], $tips));
    return [
        ['Which places start a new tourist tax in 2027?', implode(', ', $new) . ' and ' . $last . ' have approved a visitor tax that they did not charge in 2026. Tromsø and Lofoten have not announced a start date yet.'],
        ['Which US city in the index adds the most hotel tax?', $us[0]['place'] . '. On a $200 room for 7 nights the tax is ' . rmt_tfi_range(rmt_tfi_cost($us[0], RMT_TFI_DEFAULT)) . ' (' . $us[0]['rate'] . '). ' . $us[1]['place'] . ' is next at ' . rmt_tfi_range(rmt_tfi_cost($us[1], RMT_TFI_DEFAULT)) . '.'],
        ['What do cruise gratuities cost a family of four for 7 nights?', 'Between ' . rmt_tfi_range([$lo, $lo]) . ' and ' . rmt_tfi_range([$hi, $hi]) . ' for two adults and two children aged 3 to 16, depending on the line and the cabin. The daily rate is charged per person, children included.'],
        ['Can I use this table in an article?', 'Yes. The table is free to quote, chart and republish under the CC BY 4.0 license with a link to this page. Copy the citation or the embed code on this page, or download the CSV.'],
    ];
}

/** GET /2027-travel-fees-index */
function fees_index_page(array $a): void {
    $in = rmt_tfi_input();
    $sort = isset(RMT_TFI_SORTS[input('sort')]) ? input('sort') : 'type';
    $type = isset(RMT_TFI_TYPES[input('type')]) ? input('type') : '';
    $rows = rmt_tfi_sorted($in, $sort);
    $ids = array_column($rows, 'id');
    $pair = [in_array(input('a'), $ids, true) ? input('a') : 'amsterdam', in_array(input('b'), $ids, true) ? input('b') : 'new-york'];
    $faq = rmt_tfi_faq();
    $meta = [
        'title' => '2027 travel fees index: tourist taxes, hotel taxes and cruise fees | RuinMyTrip',
        'description' => count($rows) . ' travel charges in one table: every 2027 tourist tax change we have confirmed, US hotel taxes, cruise gratuities and port fees, priced for a family of four with the official source.',
        'canonical' => url(RMT_TFI_PATH),
        'jsonld' => rmt_tool_jsonld(RMT_TFI_PATH, null, [
            'name' => RMT_TFI_NAME,
            'description' => 'Tourist tax changes for 2027, hotel tax rates in ' . count(RMT_TFI_US_SRC) . ' US cities, daily gratuities on ' . count(RMT_CRUISE_TIPS) . ' cruise lines and cruise port fees, each with its official or company source and the cost for two adults and two children over 7 nights.',
            'dateModified' => RMT_TFI_CHECKED, 'temporalCoverage' => '2027',
            'license' => 'https://creativecommons.org/licenses/by/4.0/',
            'variableMeasured' => ['Place', 'Type of charge', 'Rate', 'Start date', 'Cost for a family of four over 7 nights in US dollars'],
            'distribution' => [['@type' => 'DataDownload', 'encodingFormat' => 'text/csv', 'contentUrl' => url(RMT_TFI_PATH . '.csv')]],
        ], $faq),
    ];
    if ($_GET) $meta['robots'] = 'noindex, follow';
    view('fees_index', ['rows' => $rows, 'in' => $in, 'sort' => $sort, 'type' => $type, 'pair' => $pair, 'faq' => $faq, 'pending' => rmt_tt27_pending()], $meta);
}

/** GET /2027-travel-fees-index.csv */
function fees_index_csv(array $a): void {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ruinmytrip-2027-travel-fees-index.csv"');
    $f = fopen('php://output', 'w');
    fputcsv($f, ['place', 'where', 'type', 'rate', 'before', 'starts', 'family_of_4_7_nights_usd_low', 'family_of_4_7_nights_usd_high', 'notes', 'source', 'source_url', 'more_source_urls', 'source_read'], ',', '"', '');
    foreach (rmt_tfi_rows() as $r) {
        [$lo, $hi] = rmt_tfi_cost($r, RMT_TFI_DEFAULT);
        fputcsv($f, [$r['place'], $r['sub'], RMT_TFI_TYPES[$r['type']], $r['rate'], $r['was'], $r['when'],
            number_format($lo, 2, '.', ''), number_format($hi, 2, '.', ''), $r['note'], $r['source_name'], $r['source'], implode(' ', array_column($r['also'], 1)), $r['read']], ',', '"', '');
    }
    fclose($f);
}
