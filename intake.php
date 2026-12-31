<?php
declare(strict_types=1);

/**
 * Checks startup submissions and puts them in one clean shape for a human reviewer.
 *
 *   php intake.php submissions.json > result.json
 *
 * It never scores, rejects, merges or deletes a submission, and it never fills in a missing answer.
 */

// Example list. Replace it with the stages your own form offers.
const STAGES = ['idea', 'prototype', 'pilot', 'first_sales', 'scaling'];

// Only these fields reach a reviewer. Anything else, such as badge interest, is left out and named.
const FIELDS = ['company', 'website', 'country', 'founded', 'stage', 'contact_email', 'summary'];

/** $known holds cleaned records already on the website, so new entries are compared with those too. */
function intake(array $submissions, array $known = []): array
{
    $results = [];
    foreach ($submissions as $raw) {
        $id = (string) ($raw['id'] ?? '');
        $record = clean_record($raw);
        $issues = find_issues($record);
        $match = find_match($record, $known);

        $results[] = [
            'id' => $id,
            'status' => $match ? 'possible_duplicate' : ($issues ? 'needs_information' : 'ready_for_review'),
            'record' => $record,
            'issues' => $issues,
            'duplicate' => $match,
            'left_out' => array_values(array_diff(array_keys($raw), FIELDS, ['id'])),
        ];
        $known[] = ['id' => $id] + $record;
    }
    return $results;
}

function clean_record(array $raw): array
{
    $text = [];
    foreach (FIELDS as $field) {
        $value = $raw[$field] ?? '';
        $text[$field] = is_scalar($value) ? trim((string) preg_replace('/\s+/u', ' ', (string) $value)) : '';
    }
    $text['website'] = website_host($text['website']);
    $text['country'] = strtoupper($text['country']);
    $text['stage'] = str_replace([' ', '-'], '_', strtolower($text['stage']));
    $text['contact_email'] = strtolower($text['contact_email']);

    return array_map(fn(string $value) => $value === '' ? null : $value, $text);
}

function find_issues(array $record): array
{
    $issues = [];
    foreach ($record as $field => $value) {
        if ($value === null) {
            $issues[] = ['field' => $field, 'problem' => 'missing', 'ask' => question($field)];
        } elseif (!is_valid($field, $value)) {
            $issues[] = ['field' => $field, 'problem' => 'not_valid', 'ask' => question($field)];
        }
    }
    return $issues;
}

function is_valid(string $field, string $value): bool
{
    return match ($field) {
        'website' => (bool) preg_match('/^([a-z0-9-]+\.)+[a-z]{2,}$/', $value),
        'country' => (bool) preg_match('/^[A-Z]{2}$/', $value),
        'founded' => (bool) preg_match('/^\d{4}$/', $value) && (int) $value >= 1900 && (int) $value <= (int) date('Y'),
        'stage' => in_array($value, STAGES, true),
        'contact_email' => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
        default => true,
    };
}

/** Text a person can send to the founder. Nothing is sent from here. */
function question(string $field): string
{
    return match ($field) {
        'stage' => 'Which development stage are you at? ' . str_replace('_', ' ', implode(', ', STAGES)) . '.',
        'country' => 'In which country is the company registered? Please use the two-letter code.',
        'founded' => 'In which year was the company founded?',
        default => 'Please check this field: ' . str_replace('_', ' ', $field) . '.',
    };
}

/** Same website, or same company name in the same country. */
function find_match(array $record, array $known): ?array
{
    foreach ($known as $other) {
        $same_site = $record['website'] !== null && $record['website'] === $other['website'];
        $same_name = $record['company'] !== null && $other['company'] !== null
            && $record['country'] === $other['country']
            && name_key($record['company']) === name_key($other['company']);

        if ($same_site || $same_name) {
            $differs = array_filter(FIELDS, fn(string $field) => $record[$field] !== $other[$field]);
            return [
                'of' => $other['id'],
                'because' => $same_site ? 'same website' : 'same name and country',
                'differs_in' => array_values($differs),
            ];
        }
    }
    return null;
}

function website_host(string $url): string
{
    $host = preg_replace('~^[a-z]+://~', '', strtolower($url));
    return (string) preg_replace(['~[/?#:].*$~', '~^www\.~'], '', $host);
}

function name_key(string $name): string
{
    $name = mb_strtolower($name);
    $name = preg_replace('/\b(ag|gmbh|sa|sàrl|sarl|ltd|inc)\b\.?/u', '', $name);
    return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', $name);
}

if (PHP_SAPI === 'cli' && realpath($_SERVER['argv'][0] ?? '') === __FILE__) {
    $text = is_file($argv[1] ?? '') ? file_get_contents($argv[1]) : '';
    $submissions = json_decode($text, true);
    if (!is_array($submissions) || !array_is_list($submissions)) {
        fwrite(STDERR, "Usage: php intake.php submissions.json   (the file must hold a JSON list)\n");
        exit(1);
    }
    echo json_encode(intake($submissions), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), "\n";
}
