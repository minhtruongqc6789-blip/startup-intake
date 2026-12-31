<?php
declare(strict_types=1);
require __DIR__ . '/intake.php';

$failed = 0;
function check(string $what, mixed $got, mixed $want): void
{
    global $failed;
    $ok = $got === $want;
    $failed += $ok ? 0 : 1;
    echo $ok ? 'ok    ' : 'FAIL  ', $what, $ok ? '' : ' | got ' . json_encode($got), "\n";
}

$rows = json_decode(file_get_contents(__DIR__ . '/submissions.json'), true);
[$complete, $incomplete, $duplicate] = $results = intake($rows);

check('complete entry is ready for a reviewer', $complete['status'], 'ready_for_review');
check('complete entry has no issues', $complete['issues'], []);
check('website is reduced to its host', $complete['record']['website'], 'alpenquell-robotics.example');
check('badge interest is left out and named', $complete['left_out'], ['badge_interest']);
check('missing stage needs information', $incomplete['status'], 'needs_information');
check('stage is the only issue', array_column($incomplete['issues'], 'field'), ['stage']);
check('missing stage is not guessed from the summary', $incomplete['record']['stage'], null);
check('second entry is a possible duplicate', $duplicate['status'], 'possible_duplicate');
check('duplicate points to the first entry', $duplicate['duplicate']['of'], 'S-001');
check('duplicate names what changed', $duplicate['duplicate']['differs_in'], ['company', 'stage', 'contact_email']);
check('no entry is dropped', array_column($results, 'id'), ['S-001', 'S-002', 'S-003']);

$one = fn(array $change) => intake([array_merge($rows[0], $change)])[0];
check('unknown stage is not accepted', $one(['stage' => 'unicorn'])['issues'][0]['problem'], 'not_valid');
check('broken email is not accepted', $one(['contact_email' => 'lena@'])['issues'][0]['field'], 'contact_email');
check('future founding year is not accepted', $one(['founded' => '2999'])['issues'][0]['field'], 'founded');
check('a list instead of text counts as missing', $one(['company' => ['x']])['issues'][0]['problem'], 'missing');

$other_site = array_merge($rows[0], ['id' => 'S-9', 'website' => 'other.example']);
check('same name and country is found', intake([$rows[0], $other_site])[1]['duplicate']['because'], 'same name and country');
$other_country = array_merge($other_site, ['country' => 'AT']);
check('same name in another country is a new entry', intake([$rows[0], $other_country])[1]['duplicate'], null);
$known = [['id' => 'P-77'] + $complete['record']];
check('entries already on the website are compared too', intake([$rows[2]], $known)[0]['duplicate']['of'], 'P-77');
check('two entries without a website do not match on that', intake([['id' => 'A', 'company' => 'Eins'], ['id' => 'B', 'company' => 'Zwei']])[1]['duplicate'], null);

echo $failed ? "\n$failed failed\n" : "\nAll passed\n";
exit($failed ? 1 : 0);
