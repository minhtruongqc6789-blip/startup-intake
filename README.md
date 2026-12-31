# Startup intake check

A small PHP script that checks startup submissions and puts them in one clean shape for a human reviewer. Every company and address here is made up.

```
php intake.php submissions.json > result.json
php test.php
```

It needs PHP 8.1 or newer with mbstring, and no packages.

## What happens to the three submissions

| Submission | Status | What a person sees |
|---|---|---|
| S-001, complete | `ready_for_review` | A clean record. The badge interest from the form is left out of it. |
| S-002, no development stage | `needs_information` | The missing field and a question ready to send to the founder. The summary mentions paying schools, but the script does not guess a stage from that. |
| S-003, second entry from S-001 | `possible_duplicate` | A link to S-001 and the fields that differ: company, stage, email. Someone decides which entry is current. |

Two entries match when they share a website, or a company name and country. The script never scores, rejects, merges or deletes anything.

## How it could connect

**1. ProcessWire website.** Each form entry is saved as an unpublished `submission` page. A hook runs the check once and stores the result on that page. `$known` holds the earlier submissions, so duplicates are found across the whole site. This is a sketch that I have not run, because I do not know your templates and fields:

```php
// site/ready.php
$wire->addHookAfter('Pages::added', function (HookEvent $event) {
    $page = $event->arguments(0);
    if ($page->template->name !== 'submission') return;

    [$result] = intake([submission_to_array($page)], known_submissions($page));
    $page->setAndSave([
        'intake_status' => $result['status'],
        'intake_result' => json_encode($result),
    ]);
});
```

**2. Human-reviewed assessment.** Reviewers get a list of `ready_for_review` entries. The other two statuses go to a coordinator, who sends the question or settles the duplicate. Only a person gives an assessment, and it is saved with their name and the date. AI could later draft a question or a summary, marked as a draft, for a person to approve.

**3. Separate badge checkout.** The checkout asks one thing: is this startup eligible for a badge, yes or no? It cannot write to the assessment. Reviewers do not see badge interest, orders or payments, which is why the script leaves `badge_interest` out and only names it under `left_out`.

## Limits

- The stage list is an example. Replace it with the one from your form.
- An email address is checked for its form only, not whether it exists.
- A company that changes both its name and its website is not recognised as a duplicate.
- Real submissions hold personal data. Access, retention and deletion need your rules before this goes live.

## Who did what

Claude Code wrote the script, the tests and this text, well inside the 30 minutes. Minh Truong directs the work and decides what is sent. The 19 tests pass on PHP 8.1 and 8.5.
