<?php
declare(strict_types=1);

/**
 * Cruise countdown planner (2026-12-05, preview only).
 *
 * A single player page for the one group that already has a room here (app/sailings.php): somebody
 * who has booked a cruise. Ship and sail day in, a dated "before you go" list out, with the days
 * left. It works with no account and no other member, ticks are kept in the browser, and when the
 * sailing has members the page says how many and links to the room.
 *
 * Nothing here states a rule of any cruise line, port or country. Every item is a thing to check or
 * decide, written so it is true for every line; the booking confirmation holds the actual terms.
 */

/** City pages that are cruise embarkation or call ports get the planner card (views/_cruise_cta.php). */
const RMT_CRUISE_PORTS = ['amsterdam-netherlands', 'athens-greece', 'barcelona-spain', 'cartagena-colombia',
    'copenhagen-denmark', 'dubrovnik-croatia', 'istanbul-turkiye', 'lisbon-portugal', 'miami-usa',
    'montego-bay-jamaica', 'naples-italy', 'nassau-bahamas', 'new-orleans-usa', 'nice-france',
    'reykjavik-iceland', 'santorini-greece', 'singapore', 'stockholm-sweden', 'sydney-australia',
    'vancouver-canada', 'venice-italy'];

/** @return list<array{from:int,to:int,label:string,items:list<array{k:string,t:string,d:string}>}> days before sailing, from >= to */
function rmt_cp_stages(): array {
    return [
        ['from' => 100000, 'to' => 90, 'label' => 'Now to 90 days out', 'items' => [
            ['passport', 'Check your passport against every country on the route', 'Compare the expiry date with the entry rules of each country you call at and with your cruise line\'s own rules. Both can apply, and your line\'s page for your sailing is the one to read.'],
            ['terms', 'Find your final payment and cancellation dates', 'They are on the booking confirmation. Put the final payment date in your calendar so it is not a surprise.'],
            ['cover', 'Decide on trip cover and read what it excludes', 'Look at what your card or a separate policy covers for cancellation, medical care and missed ships, and what it leaves out.'],
            ['ports', 'List the ports, arrival times and the all aboard time for each', 'The all aboard time is the one that matters. Write it next to every port day.'],
        ]],
        ['from' => 89, 'to' => 30, 'label' => '90 to 30 days out', 'items' => [
            ['excursions', 'Choose how you will spend each port day', 'Compare the line\'s tours with independent ones. For any independent tour ask who gets you back to the ship if it runs late.'],
            ['extras', 'Price the extras before you pay for them', 'Gratuities, drink packages, wifi and specialty dining are usually shown in your booking. Work out what you will actually use.'],
            ['room', 'See who else is on your sailing', 'People on the same ship and date can share a tour or a table. The sailing room shows members and nobody sees your cabin or contact details.'],
            ['flights', 'Check your flights and your route to the port', 'If you fly in, think about arriving the day before. A cancelled flight on departure day is the usual way people miss a ship.'],
        ]],
        ['from' => 29, 'to' => 8, 'label' => '30 to 8 days out', 'items' => [
            ['checkin', 'Complete online check in and pick a boarding time', 'Most lines ask for this before you arrive. Documents, payment card and any health form your line requires usually go in here.'],
            ['bank', 'Tell your bank, and sort out phone data', 'Roaming and ship wifi can cost more than expected. Decide what you will switch off.'],
            ['docs', 'Save your documents where there is no signal', 'Passport page, booking, insurance policy number and emergency contacts, on your phone and on paper.'],
            ['meds', 'Plan your medication', 'Pack enough for the whole trip plus spare days in your hand luggage, with the pharmacy label.'],
        ]],
        ['from' => 7, 'to' => 1, 'label' => 'Final week', 'items' => [
            ['itinerary', 'Check for itinerary changes', 'Lines can change ports and times. Look at your booking and the line\'s app for notices.'],
            ['pack', 'Pack the hand luggage for day one', 'Your suitcase may reach the cabin hours after you board. Swimwear, medication, chargers and documents go with you.'],
            ['weather', 'Look at the weather at each port', 'It decides what you pack and which port day plans are worth keeping.'],
        ]],
        ['from' => 0, 'to' => -100000, 'label' => 'Sailing day and on board', 'items' => [
            ['muster', 'Attend the safety drill', 'It is the one thing every ship requires of everybody.'],
            ['allaboard', 'Be back well before all aboard', 'Set a phone alarm for each port with the time on your itinerary, not the time you think it is.'],
            ['warn', 'Tell the next traveler what nearly ruined your trip', 'One sentence about a port, a tour or a charge helps the next person on your sailing.'],
        ]],
    ];
}

/** Whole days from today to the sail day; negative when it has sailed. */
function rmt_cp_days_to(string $date, ?string $today = null): int {
    $a = new DateTimeImmutable($today ?? date('Y-m-d'));
    $b = new DateTimeImmutable($date);
    return (int) $a->diff($b)->format('%r%a');
}

/** The stage a given number of days before sailing falls in. */
function rmt_cp_stage_index(int $days): int {
    foreach (rmt_cp_stages() as $i => $s) if ($days <= $s['from'] && $days >= $s['to']) return $i;
    return 0;
}

/** GET /cruise-planner */
function cruise_plan_page(array $a): void {
    $ship = trim(mb_substr((string) input('ship'), 0, 60));
    $date = trim((string) input('date'));
    $ok = $ship !== '' && rmt_sailing_valid_date($date);
    $days = $ok ? rmt_cp_days_to($date) : null;
    $members = [];
    $path = null;
    if ($ok && rmt_buddy_ship_key($ship) !== null) {
        $path = rmt_sailing_path($ship, $date);
        $me = current_user();
        $members = rmt_sailing_members((string) rmt_buddy_ship_key($ship), $date, $me ? (int) $me['id'] : null);
    }
    $meta = [
        'title' => 'Cruise checklist by date: what to do 90, 30 and 7 days before you sail | RuinMyTrip',
        'description' => 'Enter your ship and sail day to get a dated checklist of what to check before you go: passport, payments, port days, extras and the people on your sailing. Free, no account.',
        'canonical' => url('cruise-planner'),
    ];
    // No robots tag (owner, 2026-11-18): the canonical folds every ship and date into the one page.
    if ($ok && $days >= 0) rmt_track_once_for('planner_start', rmt_sailing_ship_slug($ship) . ':' . $date, ['source' => 'buddies']);
    view('cruise_plan', compact('ship', 'date', 'ok', 'days', 'members', 'path'), $meta);
}
