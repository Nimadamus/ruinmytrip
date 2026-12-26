<?php
declare(strict_types=1);

/**
 * Affiliate slots under the claim checker's free result (2026-12-26). OFF.
 *
 * Two switches must both be set on the server before anything is drawn:
 *   RMT_AFFILIATES=1            the master switch, 0 or unset by default
 *   the program's own URL       e.g. PARTNER_AIRHELP_URL, only after the owner has joined it
 *
 * The rules of app/partners.php apply here too: the free answer comes first and is complete, the
 * words "Paid link" sit next to the link, the link is rel="sponsored", and what a program pays never
 * decides what is shown. A slot appears only for the problem it fits. Embeds never carry one.
 * tests/claim_checker_test.php holds all of it.
 */
const RMT_AFFILIATE_SLOTS = [
    'airhelp' => [
        'env' => 'PARTNER_AIRHELP_URL', 'for' => ['problem' => ['delay', 'cancel'], 'route' => ['eu', 'uk']],
        'title' => 'Rather not chase the airline yourself?',
        'text' => 'A claim service such as AirHelp files the claim and keeps a share of what it recovers. Everything above can be done yourself for free.',
        'cta' => 'See what AirHelp charges',
    ],
    'insurance' => [
        'env' => 'PARTNER_INSURANCE_URL', 'for' => ['problem' => ['bag', 'cancel', 'delay']],
        'title' => 'Before the next trip',
        'text' => 'Travel insurance does not cover something that has already happened. For the next trip, compare what each policy says about delays, bags and missed departures.',
        'cta' => 'Compare travel insurance',
    ],
    'shore' => [
        'env' => 'PARTNER_SHORE_URL', 'for' => ['problem' => ['cruise']],
        'title' => 'Booking the next port yourself?',
        'text' => 'Read what the tour company does when a ship skips the port before you pay.',
        'cta' => 'See shore excursions',
    ],
];

/** The master switch. Off unless the server says exactly 1. */
function rmt_affiliates_on(): bool {
    return trim((string) (getenv('RMT_AFFILIATES') ?: '0')) === '1';
}

/** @return list<array{key:string,url:string,title:string,text:string,cta:string}> the slots that fit these answers */
function rmt_affiliate_slots(array $in): array {
    if (!rmt_affiliates_on() || rmt_embed_request()) return [];
    $out = [];
    foreach (RMT_AFFILIATE_SLOTS as $key => $s) {
        foreach ($s['for'] as $q => $any) if (!in_array($in[$q] ?? '', $any, true)) continue 2;
        $url = trim((string) (getenv($s['env']) ?: ''));
        if (!preg_match('#^https://[a-z0-9.-]+\.[a-z]{2,}(/|$)#i', $url)) continue;
        $out[] = ['key' => $key, 'url' => $url, 'title' => $s['title'], 'text' => $s['text'], 'cta' => $s['cta']];
    }
    return $out;
}
