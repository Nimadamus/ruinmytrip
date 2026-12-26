<?php
/**
 * Ticket and pass notes merged into place and city pages (database/seo/merged_notes.json).
 * Each old /blog address has exactly one live target, and the whole text is on that target.
 *   php tests/merged_notes_test.php
 */
declare(strict_types=1);
define('BASE_PATH', dirname(__DIR__));

$GLOBALS['noPlaces'] = false;
$GLOBALS['ran'] = [];
function url(string $p = ''): string { return '/' . $p; }
function e(?string $s): string { return htmlspecialchars((string) $s, ENT_QUOTES); }
const RMT_EDITORIAL_ROLE = 'editorial';
/** A tiny fake database: every place and city exists; blog rows come from $GLOBALS['rows']. */
function q_one(string $sql, array $a = []): ?array {
    if (str_contains($sql, 'FROM places')) return $GLOBALS['noPlaces'] ? null : ['x' => 1];
    if (str_contains($sql, 'FROM users')) return ['id' => 1];
    if (str_contains($sql, 'FROM blog_posts')) return $GLOBALS['rows'][$a[0]] ?? null;
    return ['x' => 1, 'name' => 'City', 'hero_url' => null];
}
function db(): object {
    return new class {
        public function prepare(string $sql): object {
            return new class {
                public function execute(array $a): bool { $GLOBALS['ran'][] = $a; return true; }
            };
        }
    };
}
require BASE_PATH . '/app/editorial_blog.php';

$pass = 0; $fail = 0;
function ok(bool $c, string $m): void { global $pass, $fail; if ($c) { $pass++; } else { $fail++; echo "FAIL  $m\n"; } }
$plain = static fn(string $h): string => trim((string) preg_replace('/\s+/', ' ', strip_tags($h)));

$items = array_column(rmt_editorial_blog_items(), null, 'slug');
$notes = array_keys(rmt_merged_notes_config()['notes']);
ok(count($notes) === 120, 'the merge list holds 120 notes (' . count($notes) . ')');
ok((bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', rmt_merged_notes_config()['on']), 'the merge has a day');
foreach ($notes as $n) {
    ok(isset($items[$n]), "$n is in blog.json");
    ok((bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) rmt_merged_notes_config()['notes'][$n]), "$n knows the day it moved");
    $to = rmt_merged_note_target($n);
    ok($to !== null, "$n has a target");
    $on = array_column(rmt_merged_notes_for((string) $to), null, 'slug');
    ok(isset($on[$n]) && $plain($on[$n]['body']) === $plain((string) $items[$n]['body']), "$n keeps its whole text on $to");
    ok(isset($on[$n]) && !str_contains($on[$n]['body'], '<h2'), "$n headings sit below the page's own");
    ok(!isset($items[basename((string) $to)]), "$n does not redirect to another note");
}
foreach ($items as $s => $p) {
    if (preg_match_all('#/blog/([a-z0-9\-]+)#', (string) $p['body'], $m)) {
        foreach ($m[1] as $l) ok(!rmt_is_merged_note($l), "$s links the merged address of $l");
    }
}
ok(rmt_merged_note_target('vasa-museum-tickets-2026') === '/p/vasa-museum-stockholm', 'a paired note goes to its place');
ok(rmt_merged_note_target('tourist-taxes-2026') === null, 'an unmerged note goes nowhere');
$GLOBALS['noPlaces'] = true;
ok(rmt_merged_note_target('vasa-museum-tickets-2026') === '/d/stockholm-sweden', 'a closed place falls back to the city');
ok(in_array('vasa-museum-tickets-2026', array_column(rmt_merged_notes_for('/d/stockholm-sweden'), 'slug'), true), 'and the city then prints it');
$GLOBALS['noPlaces'] = false;

// Publishing: a merged note is stored as 'merged', and a second run has nothing left to do.
$GLOBALS['rows'] = [];
rmt_upsert_editorial_blog();
$rows = [];
foreach ($GLOBALS['ran'] as $r) {
    $rows[$r[1]] = ['id' => 1, 'title' => $r[2], 'summary' => $r[3], 'body' => $r[4], 'cover_url' => $r[5], 'category' => $r[6], 'status' => $r[7]];
}
ok(count(array_filter($rows, static fn($r) => $r['status'] === 'merged')) === 120, 'publishing stores 120 notes as merged');
ok($rows['tourist-taxes-2026']['status'] === 'published', 'a tax note stays published');
$GLOBALS['rows'] = $rows;
ok(rmt_upsert_editorial_blog() === 0, 'a second publish changes nothing');
$GLOBALS['rows']['tourist-taxes-2026']['status'] = 'removed';
ok(rmt_upsert_editorial_blog() === 0, 'a removed post is not brought back');
$GLOBALS['rows']['vasa-museum-tickets-2026']['status'] = 'published';
ok(rmt_upsert_editorial_blog() === 1, 'a note still marked published is moved to merged');

echo "merged_notes_test: $pass passed, $fail failed\n";
exit($fail ? 1 : 0);
