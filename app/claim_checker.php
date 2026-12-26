<?php
declare(strict_types=1);

/**
 * "Trip ruined? Check what you can claim" (/trip-claim-checker, 2026-12-26).
 *
 * One function decides everything: rmt_claim_result(). It takes the answers and returns the rule that
 * applies, what to do and by when. The page works as a plain form with no JavaScript, and the script
 * only swaps the result in place. No account, nothing saved, nothing sent anywhere.
 *
 * Every rule below was read on the page it links to on RMT_CLAIM_CHECKED. A rule nobody could point
 * at on an official or company page is not here. tests/claim_checker_test.php holds the amounts.
 */
const RMT_CLAIM_PATH = 'trip-claim-checker';
const RMT_CLAIM_CHECKED = '2026-12-26';

const RMT_CLAIM_SRC = [
    'eu'     => ['https://europa.eu/youreurope/citizens/travel/passenger-rights/air/index_en.htm', 'European Union, air passenger rights'],
    'ukd'    => ['https://www.caa.co.uk/passengers-and-public/resolving-travel-problems/delays-and-cancellations/delays/', 'UK Civil Aviation Authority, delays'],
    'ukc'    => ['https://www.caa.co.uk/passengers-and-public/resolving-travel-problems/delays-and-cancellations/cancellations/', 'UK Civil Aviation Authority, cancellations'],
    'uk7'    => ['https://www.legislation.gov.uk/eur/2004/261/article/7', 'UK261, article 7'],
    'ca'     => ['https://protection-passager-passenger.otc-cta.gc.ca/en/refunds-and-compensation/flight-delays-cancellations-rebooking-refunds-compensation', 'Canadian Transportation Agency, delays and cancellations'],
    'cac'    => ['https://protection-passager-passenger.otc-cta.gc.ca/en/air-travel-complaints', 'Canadian Transportation Agency, complaints'],
    'us260'  => ['https://www.ecfr.gov/current/title-14/part-260', 'US rules, 14 CFR part 260'],
    'us254'  => ['https://www.ecfr.gov/current/title-14/part-254', 'US rules, 14 CFR part 254'],
    'us259'  => ['https://www.ecfr.gov/current/title-14/section-259.7', 'US rules, 14 CFR 259.7'],
    'usnone' => ['https://www.federalregister.gov/documents/2025/11/17/2025-20042/airline-passenger-rights-withdrawal', 'Federal Register, November 2025'],
    'mc'     => ['https://www.legislation.gov.uk/ukpga/Eliz2/9-10/27/schedule/1B', 'Montreal Convention, full text'],
    'mcsdr'  => ['https://www.legislation.gov.uk/uksi/2025/123/made', 'Montreal Convention limits, 2025 order'],
    'card'   => ['https://www.ecfr.gov/current/title-12/chapter-X/part-1026/subpart-B/section-1026.13', 'US rules, 12 CFR 1026.13'],
    'fee'    => ['https://www.ecfr.gov/current/title-16/part-464', 'US rules, 16 CFR part 464'],
    'ftc'    => ['https://reportfraud.ftc.gov/', 'Federal Trade Commission, report page'],
    'euprice' => ['https://europa.eu/youreurope/citizens/consumers/shopping/pricing-payments/index_en.htm', 'European Union, pricing and payments'],
    'ukprice' => ['https://www.legislation.gov.uk/ukpga/2024/13/section/230', 'UK Digital Markets, Competition and Consumers Act 2024, section 230'],
    'eupkg'  => ['https://europa.eu/youreurope/citizens/travel/holidays/package-travel/index_en.htm', 'European Union, package travel'],
    'carnival' => ['https://www.carnival.com/popups/bookingengine/reservation-terms-and-conditions', 'Carnival, reservation terms'],
    'rcskip' => ['https://www.royalcaribbean.com/faq/questions/do-i-receive-a-refund-for-my-shore-excursion-if-the-ship-misses-a-port', 'Royal Caribbean, missed port'],
    'rcmiss' => ['https://www.royalcaribbean.com/faq/questions/miss-departure-time', 'Royal Caribbean, missed departure'],
];

/** Every question, its answers, and which answers to earlier questions bring it up. First answer is the default. */
const RMT_CLAIM_ASK = [
    'problem' => ['label' => 'What went wrong?', 'options' => [
        'delay' => 'Flight delayed 3 hours or more', 'cancel' => 'Flight cancelled', 'bag' => 'Bag delayed, damaged or lost',
        'cruise' => 'Missed cruise port or missed the ship', 'hotel' => 'Surprise hotel or resort fee']],
    'route' => ['label' => 'Where was the flight?', 'when' => ['problem' => ['delay', 'cancel', 'bag']], 'options' => [
        'us' => 'US domestic', 'eu' => 'Leaving the EU, or into the EU on an EU airline', 'uk' => 'Leaving the UK, or into the UK on a UK or EU airline',
        'usintl' => 'Between the US and another country', 'ca' => 'To, from or within Canada', 'other' => 'Anywhere else']],
    'km' => ['label' => 'How long was the route?', 'when' => ['problem' => ['delay', 'cancel'], 'route' => ['eu', 'uk']], 'options' => [
        'short' => 'Up to 1,500 km (London to Rome)', 'mid' => '1,500 to 3,500 km (London to Marrakesh)', 'long' => 'Over 3,500 km (London to New York)']],
    'notice' => ['label' => 'When were you told it was cancelled?', 'when' => ['problem' => ['cancel'], 'route' => ['eu', 'uk', 'ca']], 'options' => [
        'd7' => 'Less than 7 days before', 'd14' => '7 to 14 days before', 'more' => 'More than 14 days before']],
    'flew' => ['label' => 'Did you still travel with the airline?', 'when' => ['problem' => ['delay', 'cancel']], 'options' => [
        'yes' => 'Yes, on that flight or a replacement', 'no' => 'No, I gave up the trip or made my own way']],
    'late' => ['label' => 'How late did you arrive, or would you have?', 'when' => ['problem' => ['delay', 'cancel']], 'options' => [
        'h3' => '3 to 4 hours', 'h4' => '4 to 6 hours', 'h6' => '6 to 9 hours', 'h9' => '9 hours or more', 'h2' => '2 to 3 hours', 'h0' => 'Under 2 hours']],
    'cause' => ['label' => 'What reason did the airline give?', 'when' => ['problem' => ['delay', 'cancel'], 'route' => ['eu', 'uk', 'ca']], 'options' => [
        'unsure' => 'None, or I am not sure', 'airline' => 'Crew, technical or scheduling', 'outside' => 'Weather, air traffic control or security']],
    'bag' => ['label' => 'What happened to the bag?', 'when' => ['problem' => ['bag']], 'options' => [
        'delayed' => 'It came late, or has not come yet', 'damaged' => 'It was damaged', 'lost' => 'The airline says it is lost, or 21 days have passed']],
    'ship' => ['label' => 'What happened?', 'when' => ['problem' => ['cruise']], 'options' => [
        'skipped' => 'The ship skipped a port', 'missed' => 'I missed the ship']],
    'line' => ['label' => 'Which cruise line?', 'when' => ['problem' => ['cruise']], 'options' => [
        'royal' => 'Royal Caribbean', 'carnival' => 'Carnival', 'other' => 'Another line']],
    'booked' => ['label' => 'Where did you book the cruise?', 'when' => ['problem' => ['cruise']], 'options' => [
        'us' => 'United States', 'eu' => 'European Union', 'other' => 'Somewhere else']],
    'stay' => ['label' => 'Where was the hotel?', 'when' => ['problem' => ['hotel']], 'options' => [
        'us' => 'United States', 'eu' => 'European Union', 'uk' => 'United Kingdom', 'other' => 'Somewhere else']],
    'shown' => ['label' => 'Was the fee in the first price you saw?', 'when' => ['problem' => ['hotel']], 'options' => [
        'no' => 'No, it appeared later or at the desk', 'yes' => 'Yes, it was included or shown clearly']],
];

/** Does this question apply, given the answers so far? */
function rmt_claim_applies(string $key, array $in): bool {
    if ($key === 'late' && $in['problem'] === 'cancel' && $in['flew'] === 'no') return false;
    foreach (RMT_CLAIM_ASK[$key]['when'] ?? [] as $q => $any) if (!in_array($in[$q] ?? '', $any, true)) return false;
    return true;
}

/** The answers from the address, with anything unknown replaced by the default. */
function rmt_claim_input(?array $from = null): array {
    $in = [];
    foreach (RMT_CLAIM_ASK as $k => $q) {
        $v = $from === null ? input($k) : ($from[$k] ?? '');
        $in[$k] = is_string($v) && isset($q['options'][$v]) ? $v : (string) array_key_first($q['options']);
        // An answer to a question that is not on screen must not change the result.
        if (!rmt_claim_applies($k, $in)) $in[$k] = (string) array_key_first($q['options']);
    }
    return $in;
}

/** EU261 or UK261 money per person: [low, high] in whole euros or pounds, or null when none is due. */
function rmt_claim_261(array $in): ?array {
    $full = ($in['route'] === 'eu' ? ['short' => 250, 'mid' => 400, 'long' => 600] : ['short' => 220, 'mid' => 350, 'long' => 520])[$in['km']];
    $h = (int) substr($in['late'], 1);
    if ($in['problem'] === 'delay') {
        if ($h < 3) return null;
        $v = $in['km'] === 'long' && $h === 3 ? intdiv($full, 2) : $full;
        return [$v, $v];
    }
    if ($in['notice'] === 'more') return null;
    if ($in['flew'] === 'no') return [0, $full];           // turns on the replacement the airline offered
    $half = $h < ['short' => 2, 'mid' => 3, 'long' => 4][$in['km']];
    $v = $half ? intdiv($full, 2) : $full;
    // Nothing is due when the replacement also left close to the original time.
    $free = $in['notice'] === 'd7' ? $h < 2 : $h < 4;
    return [$free ? 0 : $v, $v];
}

/** Canada, large airline and small airline, in dollars. Null under three hours. */
function rmt_claim_canada(array $in): ?array {
    $h = (int) substr($in['late'], 1);
    return $h < 3 ? null : ($h < 6 ? [400, 125] : ($h < 9 ? [700, 250] : [1000, 500]));
}

/**
 * The whole answer.
 * @return array{verdict:string,headline:string,sum:string,rules:list<array{0:string,1:string}>,steps:list<string>,dates:list<array{0:string,1:string}>}
 *         verdict is yes, maybe or no; a rule is [text, key of RMT_CLAIM_SRC]; a date is [deadline, what it is for]
 */
function rmt_claim_result(array $in): array {
    return match ($in['problem']) {
        'bag' => rmt_claim_bag($in), 'cruise' => rmt_claim_cruise($in), 'hotel' => rmt_claim_hotel($in), default => rmt_claim_flight($in),
    };
}

/** What the US refund rule says, for any scheduled flight to, from or within the US. */
function rmt_claim_us_refund(array $in, bool $domestic): array {
    $h = (int) substr($in['late'], 1);
    $big = $in['problem'] === 'cancel' || $h >= ($domestic ? 3 : 6);
    return [$big && $in['flew'] === 'no', $big];
}

function rmt_claim_flight(array $in): array {
    $r = $in['route'];
    $cancel = $in['problem'] === 'cancel';
    $what = $cancel ? 'cancellation' : 'delay';
    $outside = $in['cause'] === 'outside';
    $rules = $steps = $dates = [];
    $steps[] = 'Save the evidence now: boarding pass, booking confirmation, every message from the airline, and a photo of the departures board.';
    $steps[] = 'Ask the airline for the reason in writing. The answer often decides the claim.';

    if ($r === 'eu' || $r === 'uk') {
        $eu = $r === 'eu';
        $m = static fn(int $n): string => ($eu ? '€' : '£') . number_format($n);
        $src = $eu ? 'eu' : ($cancel ? 'ukc' : 'ukd');
        $pay = rmt_claim_261($in);
        $law = $eu ? 'EU261' : 'UK261';
        if ($pay === null) {
            $verdict = $cancel ? 'yes' : 'no';
            $headline = $cancel ? 'A refund or another flight, but no fixed compensation' : 'No fixed compensation for a delay under 3 hours';
            $sum = $cancel ? 'You were told more than 14 days ahead, so ' . $law . ' gives you the choice between your money back and another flight, and no more than that.'
                : $law . ' pays from 3 hours late at your final destination. The airline still had to look after you while you waited.';
        } elseif (!$cancel && $in['flew'] === 'no') {
            $verdict = 'maybe';
            $headline = 'Your ticket money back, if it left 5 hours late or more';
            $sum = 'That is when ' . $law . ' lets you refuse to travel and take a refund. The fixed amounts are for people who arrived late, so do not count on one if you gave up the trip.';
        } elseif ($outside) {
            $verdict = 'maybe';
            $headline = 'Probably no compensation' . ($cancel ? ', but a refund or another flight' : ', but still food and a hotel');
            $sum = 'Weather, air traffic control and security usually count as outside the airline\'s control. The amount would have been ' . ($pay[0] !== $pay[1] ? 'up to ' : '') . $m($pay[1]) . ' per person, so ask for the reason in writing.';
        } elseif ($in['flew'] === 'no') {
            $verdict = 'yes';
            $headline = 'Your ticket money back, and maybe ' . $m($pay[1]) . ' per person';
            $sum = 'The refund is your choice when the airline cancels. The extra amount depends on the replacement it offered: if none was offered, or it was much later, ask for ' . $m($pay[1]) . ' too.';
        } else {
            $verdict = $pay[0] > 0 && $in['cause'] === 'airline' ? 'yes' : 'maybe';
            $headline = ($pay[0] > 0 ? '' : 'Up to ') . $m($pay[1]) . ' per person';
            $sum = $pay[0] > 0 ? 'That is the ' . $law . ' amount for this distance and arrival time, on top of ' . ($cancel ? 'the refund or replacement flight' : 'food and a hotel while you waited') . '.'
                : 'Nothing is due if the replacement also left no more than ' . ($in['notice'] === 'd7' ? '1 hour' : '2 hours') . ' before your original time. Otherwise this is the amount.';
        }
        if ($cancel) {
            $rules[] = [$eu ? 'When a flight is cancelled you choose: your money back, another flight, or a return flight to where you started.' : 'When a flight is cancelled the airline must let you choose between a refund for the parts you have not used and another flight.', $src];
            $rules[] = ['Compensation is due when you were told less than 14 days before, unless the airline can show the cause was outside its control' . ($eu ? '. The airline has to prove when it told you.' : '.'), $src];
            if ($pay !== null) $rules[] = ['Told 7 to 14 days ahead, nothing is due if the replacement left no more than 2 hours early and arrived less than 4 hours late. Told under 7 days ahead, the limits are 1 hour early and 2 hours late.', $src];
            if ($pay !== null) $rules[] = ['The amount is halved when a replacement gets you there within 2 hours (short routes), 3 hours (medium) or 4 hours (long).', $eu ? 'eu' : 'uk7'];
        } else {
            $rules[] = [$eu ? 'Arriving 3 hours or more late pays €250 up to 1,500 km, €400 up to 3,500 km and €600 beyond that. Over 3,500 km it is €300 when you were 3 to 4 hours late.'
                : 'Arriving more than 3 hours late pays £220 under 1,500 km and £350 up to 3,500 km. Over 3,500 km it is £260 for 3 to 4 hours and £520 above 4 hours.', $src];
            $rules[] = ['If the flight leaves 5 hours late or more, you can refuse to travel and take a refund instead.', $src];
        }
        if ($eu && $in['km'] === 'long' && $pay !== null) $rules[] = ['If both airports are inside the EU the amount is €400, however long the route.', 'eu'];
        if ($eu) $rules[] = ['Strikes by the airline\'s own staff and most technical faults found in maintenance do not excuse the airline.', 'eu'];
        $rules[] = ['While you wait the airline owes you food and drink, and a hotel with transport if you have to stay overnight, whatever the cause.', $src];
        $steps[] = 'Claim from the airline that flew the plane, using its own form or by letter. Name ' . $law . ', the flight number, the date' . ($in['flew'] === 'no' ? ' and that you want your ticket refunded.' : ' and how late you arrived.');
        $steps[] = 'Add receipts for meals, a hotel or transport you had to pay for yourself.';
        $steps[] = 'Do not take a voucher unless you want one. You can insist on money.';
        $steps[] = $eu ? 'No answer in two months, or a refusal you do not accept: complain to the national authority in the country where it happened. It is free.'
            : 'No answer in eight weeks, or a refusal you do not accept: go to the airline\'s dispute scheme, or to the Civil Aviation Authority if it has none.';
        $dates[] = $eu ? ['2 months', 'for the airline to answer before you go to the national authority'] : ['8 weeks', 'for the airline to answer before you go to the dispute scheme'];
    } elseif ($r === 'ca') {
        $pay = rmt_claim_canada($in);
        $late14 = !$cancel || $in['notice'] !== 'more';
        if ($pay === null || !$late14) {
            $verdict = $cancel ? 'yes' : 'no';
            $headline = $cancel ? 'Rebooking or a refund, but no fixed compensation' : 'No fixed compensation under 3 hours';
            $sum = $pay === null ? 'Canada pays compensation from 3 hours late at your final destination.' : 'Canada pays compensation only when you were told 14 days or less before departure.';
        } elseif ($outside) {
            $verdict = 'maybe'; $headline = 'Probably no compensation, but you must be rebooked';
            $sum = 'Canada pays only when the cause was fully in the airline\'s control and not needed for safety. Ask for the reason in writing.';
        } elseif ($in['flew'] === 'no') {
            $verdict = $in['cause'] === 'airline' ? 'yes' : 'maybe'; $headline = 'A refund, and possibly compensation';
            $sum = 'If the rebooking no longer worked for your trip, the airline must refund the unused part of the ticket when the cause was in its control.';
        } else {
            $verdict = $in['cause'] === 'airline' ? 'yes' : 'maybe';
            $headline = 'CA$' . number_format($pay[0]) . ' on a large airline, CA$' . $pay[1] . ' on a small one';
            $sum = 'Per person, when the cause was fully in the airline\'s control and not needed for safety.';
        }
        $rules[] = ['Large airlines pay CA$400 for 3 to 6 hours late, CA$700 for 6 to 9 and CA$1,000 for 9 or more. Small airlines pay CA$125, CA$250 and CA$500.', 'ca'];
        $rules[] = ['It applies when the cause was fully in the airline\'s control and not required for safety, and you were told 14 days or less before departure.', 'ca'];
        $rules[] = ['The airline must rebook you free of charge. If that no longer meets your needs and the cause was in its control, it must refund the unused part.', 'ca'];
        $rules[] = ['You cannot be paid twice for the same flight under Canada\'s rules and another country\'s.', 'ca'];
        $rules[] = ['Write to the airline first. You can complain to the Agency once it has had up to 30 days to answer.', 'cac'];
        $steps[] = 'Write to the airline with the flight number, the date, how late you arrived and the amount.';
        $steps[] = 'Take money, not a voucher. The airline can give you something else only if you agree in writing.';
        $steps[] = 'No answer in 30 days, or a refusal you do not accept: file a complaint with the Canadian Transportation Agency.';
        $dates[] = ['1 year', 'from the flight to claim compensation from the airline in writing'];
        $dates[] = ['30 days', 'for the airline to pay or explain why not'];
    } elseif ($r === 'us' || $r === 'usintl') {
        [$refund, $big] = rmt_claim_us_refund($in, $r === 'us');
        $verdict = $refund ? 'yes' : 'no';
        $limit = $r === 'us' ? '3 hours' : '6 hours';
        $headline = $refund ? 'A full refund in cash' : ($big ? 'No refund, because you took the trip' : 'No automatic refund under ' . $limit);
        $sum = $refund ? 'Taxes and extras you paid for are included, and the airline cannot make you take a voucher. There is no extra compensation for the ' . $what . ' under US law.'
            : ($big ? 'The US refund rule covers people who did not accept the changed flight. US law has no cash compensation for a ' . $what . ', so what is left is whatever the airline itself promises.'
                : 'The US refund right starts at ' . $limit . ' late on this kind of flight, and US law has no cash compensation for a delay.');
        $steps[] = $refund ? 'Tell the airline you do not accept the new flight or a voucher and want the refund to your original payment method.' : 'Check the airline\'s own customer service plan for meals, a hotel or a free rebooking, and ask at the desk.';
        $steps[] = 'Ask for seat, bag and wifi fees back too if you paid for something you did not get.';
        $steps[] = 'Not paid? Complain to the airline in writing, then to the US Department of Transportation.';
        if ($refund) $steps[] = 'If you paid by credit card and the airline will not refund a flight you never got, dispute the charge with the card issuer.';
        if ($refund) $dates[] = ['7 business days', 'for the refund when you paid by credit card, 20 calendar days for other payments'];
        $dates[] = ['60 days', 'for the airline to give a full answer to a written complaint'];
        if ($refund) $dates[] = ['60 days', 'from the first card statement showing the charge, to dispute it in writing'];
    } else {
        $verdict = 'maybe';
        $headline = $cancel ? 'Ask for a refund or another flight, then your costs' : 'You may be able to recover your costs';
        $sum = 'No single rule sets an amount here. The country you left from may have its own, and most international flights fall under the Montreal Convention, which covers costs you can prove.';
        $steps[] = 'Look up the aviation authority of the country you left from and check for its own passenger rules.';
        $steps[] = 'Send the airline your receipts for meals, a hotel or missed bookings, and ask for each cost by name.';
    }

    if ($r !== 'us') {
        $rules[] = ['On an international flight the airline is liable for costs a delay caused you, up to 6,303 SDR per person, unless it took every reasonable step to avoid it. SDR is an IMF unit, so its value in your money moves daily.', 'mcsdr'];
        $dates[] = ['2 years', 'to start a court case under the Montreal Convention'];
    }
    if ($r === 'us' || $r === 'usintl') {
        $rules[] = ['If a flight to, from or within the US is cancelled, or arrives 3 hours late (domestic) or 6 hours late (international), and you do not accept the change, the airline must refund you in full automatically. Credit card refunds are due in 7 business days, others in 20 calendar days.', 'us260'];
        $rules[] = ['A voucher counts only if you agree to it.', 'us260'];
        $rules[] = ['There is no US rule that pays cash for a delay. A proposal for one was withdrawn in November 2025.', 'usnone'];
        $rules[] = ['US airlines must answer a written complaint in full within 60 days.', 'us259'];
        if ($refund) $rules[] = ['A credit card charge for a service that was not delivered can be disputed in writing within 60 days of the first statement.', 'card'];
        if ($r === 'usintl') $rules[] = ['Flying from Europe or the UK? Pick that route above as well. Those rules can pay fixed amounts on top of a refund.', 'eu'];
    } else {
        $rules[] = ['If the flight was also to or from the US and you did not travel, the US refund rule applies too.', 'us260'];
    }
    return compact('verdict', 'headline', 'sum', 'rules', 'steps', 'dates');
}

function rmt_claim_bag(array $in): array {
    $dom = $in['route'] === 'us';
    $us = $dom || $in['route'] === 'usintl';
    $late = $in['bag'] === 'delayed';
    $rules = $dates = [];
    $headline = $dom ? 'Your proven costs, and the airline cannot cap them below $4,700' : 'Your proven costs, up to 1,519 SDR per person';
    $sum = ['delayed' => 'Keep receipts for the clothes and basics you had to buy. Those are the claim.',
        'damaged' => 'The claim is the repair, or the value of the bag and what was in it.',
        'lost' => 'The claim is the value of the bag and what was in it. List it item by item.'][$in['bag']]
        . ($us && $in['bag'] !== 'damaged' ? ' You also get the checked bag fee back.' : '');
    if ($dom) {
        $rules[] = ['On US domestic flights an airline cannot limit what it pays for a lost, damaged or delayed bag to less than $4,700 per passenger. You still have to show what you lost.', 'us254'];
    } else {
        $rules[] = ['On international flights the airline is liable for lost, damaged and delayed bags up to 1,519 SDR per person. SDR is an IMF unit, so its value in your money moves daily.', 'mcsdr'];
        $rules[] = ['Write to the airline within 7 days for a damaged bag, or within 21 days of getting a delayed bag back. Miss that and the claim is gone.', 'mc'];
        $rules[] = ['A bag that has not arrived after 21 days counts as lost.', 'mc'];
        if ($in['bag'] === 'damaged') $dates[] = ['7 days', 'from getting the bag, to complain in writing'];
        if ($late) $dates[] = ['21 days', 'from getting the bag back, to complain in writing'];
        if ($late) $dates[] = ['Day 21', 'a bag still missing counts as lost'];
        $dates[] = ['2 years', 'to start a court case'];
        $rules[] = ['If the whole trip was inside one country, that country\'s own rules apply instead of the Montreal Convention.', 'mc'];
    }
    if ($us && $in['bag'] !== 'damaged') {
        $rules[] = ['The checked bag fee is refunded when the bag is more than 12 hours late on a domestic flight, 15 hours on an international flight of up to 12 hours, or 30 hours on a longer one. You need a mishandled baggage report.', 'us260'];
    }
    if ($us) { $rules[] = ['US airlines must answer a written complaint in full within 60 days.', 'us259']; $dates[] = ['60 days', 'for the airline to give a full answer to a written complaint']; }
    $steps = ['Report it at the airline\'s baggage desk before you leave the airport, and keep the report number.',
        $in['bag'] === 'damaged' ? 'Photograph the damage, the bag tag and anything broken inside.' : 'Keep the bag tag, the boarding pass and the report.',
        $late ? 'Buy what you need for the days without the bag, keep it reasonable, and keep every receipt.' : 'Write a list of what was in the bag with the price and year of each item, and add any receipts.',
        'Send the claim in writing to the last airline you flew with, even if you already filled in a form at the desk.',
        'Check your travel insurance and the card you paid with. Some cover what the airline does not.'];
    return ['verdict' => 'yes', 'headline' => $headline, 'sum' => $sum, 'rules' => $rules, 'steps' => $steps, 'dates' => $dates];
}

function rmt_claim_cruise(array $in): array {
    $rules = $dates = [];
    $eu = $in['booked'] === 'eu';
    if ($in['ship'] === 'skipped') {
        [$verdict, $headline, $sum] = match ($in['line']) {
            'royal' => ['yes', 'A refund for the shore excursion you booked with the line', 'Royal Caribbean refunds its own excursions when the ship misses the port. The missed port itself is not on that list.'],
            'carnival' => ['no', 'Little is promised for the skipped port itself', 'Carnival\'s terms let it change or skip any port for any reason. Ask about excursions, taxes and port fees you already paid.'],
            default => ['maybe', 'It depends on your cruise contract', 'Look in the contract for the words "itinerary" and "deviation". Then ask about excursions, taxes and port fees you already paid.'],
        };
        if ($in['line'] === 'royal') $rules[] = ['Royal Caribbean gives a refund when a shore excursion is cancelled because the ship missed the port.', 'rcskip'];
        if ($in['line'] === 'carnival') $rules[] = ['Carnival can "omit or change any or all port calls" for any reason.', 'carnival'];
        $steps = ['Keep the notice about the changed route: a photo of the daily program or a screenshot of the app.',
            'Ask guest services for the refund of excursions booked with the line, and check your final bill for it.',
            'Ask in writing whether the port\'s taxes and fees are being refunded.',
            'Booked a tour on your own? Contact that company the same day. Its own cancellation terms decide it.',
            'Check your travel insurance for missed port cover.'];
    } else {
        [$verdict, $headline, $sum] = match ($in['line']) {
            'royal' => ['maybe', 'No refund from the line, but it may get you to the next port', 'Royal Caribbean says you pay your own way to the next port unless its travel protection plan covers the reason.'],
            'carnival' => ['no', 'Carnival does not refund a no show', 'Travel insurance, or the airline that made you late, is the better claim.'],
            default => ['maybe', 'Start with your insurance and the airline', 'Your cruise contract decides whether the line owes anything. Look for the words "no show".'],
        };
        if ($in['line'] === 'royal') {
            $rules[] = ['Call the Emergency Travel Team. In some cases, with the right documents, you can join at the next port.', 'rcmiss'];
            $rules[] = ['Costs to reach the ship are yours unless the Royal Caribbean travel protection plan covers the reason.', 'rcmiss'];
        }
        if ($in['line'] === 'carnival') $rules[] = ['Carnival makes no refund for "no shows" unless its cancellation policy says otherwise.', 'carnival'];
        $steps = ['Call the cruise line\'s emergency number now, before you book any transport. Some ports do not let you join there.',
            'Check that you hold the passport or visa the next port asks for.',
            'If a late or cancelled flight caused it, ask the airline for written proof of the reason, then run the flight check above.',
            'Keep receipts for hotels, meals and transport to the next port.',
            'Claim on your travel insurance with the airline\'s proof and the receipts.'];
    }
    if ($eu) {
        $rules[] = ['Booked in the EU as a package, the organiser is responsible for all of it. If part of the trip falls short and cannot be put right on the spot, you may be owed compensation.', 'eupkg'];
        $steps[] = 'If it was sold as a package, complain to the organiser that sold it, not only to the ship.';
    }
    if ($in['ship'] === 'missed') $rules[] = ['If a flight inside, to or from Europe made you late, fixed compensation from the airline is separate from the cruise.', 'eu'];
    if ($in['booked'] === 'us') {
        $rules[] = ['A US credit card charge for a service that was not delivered as agreed can be disputed in writing within 60 days of the first statement. A change the contract allows is hard to win.', 'card'];
        $dates[] = ['60 days', 'from the first card statement showing the charge, to dispute it in writing'];
    }
    return compact('verdict', 'headline', 'sum', 'rules', 'steps', 'dates');
}

function rmt_claim_hotel(array $in): array {
    $rules = $dates = [];
    $late = $in['shown'] === 'no';
    $us = $in['stay'] === 'us';
    if (!$late) {
        $verdict = 'no'; $headline = 'Hard to get back if it was shown up front';
        $sum = 'A resort fee is legal when it is in the price from the start. Ask for it back only if something it pays for was closed.';
    } elseif ($in['stay'] === 'other') {
        $verdict = 'maybe'; $headline = 'Ask for it back, with the first price as proof';
        $sum = 'The rules depend on the country. A screenshot of the price you agreed to is your best argument anywhere.';
    } else {
        $verdict = 'maybe'; $headline = 'A strong case to ask for it back';
        $sum = 'The full price has to be shown before you book. ' . ($us ? 'The US rule does not promise guests a refund, but it gives you a clear point to make to the hotel and your card issuer.' : 'Point the hotel to that rule and ask for the fee back.');
    }
    if (!$late && $in['stay'] === 'other') $sum = 'Ask for it back only if something it pays for was closed.';
    if ($us) {
        $rules[] = ['Hotels and short stay rentals must show the total price, with every mandatory fee, whenever they show a price. It has to stand out more than other prices.', 'fee'];
        $rules[] = ['Government charges such as hotel tax can be left out of that price, but must be disclosed with the final amount before you agree to pay.', 'fee'];
        $rules[] = ['It is also against the rule to misdescribe what a fee is for.', 'fee'];
        if ($late) $rules[] = ['A credit card charge that is not what you agreed to can be disputed in writing within 60 days of the first statement.', 'card'];
        if ($late) $dates[] = ['60 days', 'from the first card statement showing the charge, to dispute it in writing'];
        if ($late) $dates[] = ['30 days', 'for the card issuer to acknowledge your letter, and 90 days at most to settle it'];
    } elseif ($in['stay'] === 'eu') {
        $rules[] = ['In the EU you must be told the total price, including all taxes and additional charges.', 'euprice'];
    } elseif ($in['stay'] === 'uk') {
        $rules[] = ['In the UK an offer to buy must give the total price, or say how it will be worked out if it cannot be known in advance.', 'ukprice'];
    }
    if (!$late) {
        $steps = ['Ask the hotel for the list of what the fee pays for: the pool, the gym, wifi, breakfast.',
            'Was any of it closed or missing? Ask the front desk to take that part, or all of it, off the bill before you check out.',
            'Compare the fee on the bill with the one in your booking email. If the bill is higher, start again above and choose that it was not shown.',
            'Check whether it is a city tax. That one is real and the hotel cannot waive it.'];
        return compact('verdict', 'headline', 'sum', 'rules', 'steps', 'dates');
    }
    $steps = ['Find the first price you saw: the booking email, or a screenshot of the listing.',
        'Ask the front desk to remove the fee before you check out, and show them that price.',
        'Refused? Pay under protest, get an itemized bill, and write "fee disputed" to the hotel by email the same day.',
        'If you booked through a website, send that company the same evidence.'];
    if ($us) { $steps[] = 'Paid by credit card? Dispute the fee with the card issuer in writing.'; $steps[] = 'Report the hotel to the Federal Trade Commission. It does not get your money back, but it is how the rule is enforced.'; $rules[] = ['Reports about hidden hotel fees go here.', 'ftc']; }
    if ($in['stay'] === 'eu') $steps[] = 'Hotel in another EU country? Your local European Consumer Centre can help.';
    $steps[] = 'Check whether it is a city tax. That one is real and the hotel cannot waive it.';
    return compact('verdict', 'headline', 'sum', 'rules', 'steps', 'dates');
}

/** @return list<array{0:string,1:string}> */
function rmt_claim_faq(): array {
    return [
        ['How much can I get for a flight delayed 3 hours?', 'On EU rules, €250, €400 or €600 per person by distance, or €300 on routes over 3,500 km when you were 3 to 4 hours late. On UK rules, £220, £350, £260 or £520. In Canada, from CA$400 on a large airline. US law pays no cash for a delay, only a refund if you do not travel.'],
        ['Do US airlines have to refund a cancelled flight?', 'Yes. If you do not take the replacement, the airline owes you a full refund to your original payment method, within 7 business days for credit cards and 20 calendar days for other payments. A voucher counts only if you agree to it.'],
        ['What do airlines pay for a lost bag?', 'Your proven loss, up to 1,519 SDR per person on international flights. On US domestic flights the airline cannot set its limit below $4,700. Write within 7 days for a damaged bag and within 21 days of getting a delayed bag back.'],
        ['Do I get money back if a cruise ship skips a port?', 'Usually only for excursions booked through the line. Royal Caribbean says it refunds those. Carnival\'s terms let it skip any port for any reason.'],
        ['Is this legal advice?', 'No. It is a summary of published rules with a link to each one. The rule itself, and your ticket or contract, decide your case.'],
    ];
}

/** GET /trip-claim-checker */
function claim_checker_page(array $a): void {
    $in = rmt_claim_input();
    $faq = rmt_claim_faq();
    $meta = [
        'title' => 'Trip ruined? Check what you can claim: flights, bags, cruises, hotels | RuinMyTrip',
        'description' => 'Pick what went wrong and see the rule that applies: US refunds, EU and UK compensation, lost bags, missed cruise ports and surprise hotel fees, with a checklist to print. No account.',
        'canonical' => url(RMT_CLAIM_PATH),
        'jsonld' => jsonld(['@context' => 'https://schema.org', '@type' => 'WebApplication', 'name' => 'Trip claim checker', 'url' => url(RMT_CLAIM_PATH),
                'applicationCategory' => 'TravelApplication', 'operatingSystem' => 'Any', 'offers' => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'USD']])
            . jsonld(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(
                static fn($f) => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], $faq)]),
    ];
    if ($_GET) $meta['robots'] = 'noindex, follow';
    view('claim_checker', ['in' => $in, 'res' => rmt_claim_result($in), 'faq' => $faq, 'asked' => (bool) $_GET], $meta);
}
