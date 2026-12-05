# Changes

## v0.1.8

Sortable tables, sentence-case names and fixes from a pre-submission audit of 0.1.7. No
database change.

- Every list sorts from its column headers, ascending and descending, and each user's choice is
  kept: the decision report, the review queue (pending, completed and self-select lists, each on
  its own), Assign reviewers, Unvetted submissions, Pending notifications and the activity index.
- Decision report:
  - Average sorts highest first on its first click, ties go to the title, and submissions with no
    review come last, so the organiser can decide from the top down to the borderline. Passing
    grade, "Select all over" and Apply to selected work on the sorted rows.
  - Every column except the checkbox and Title can be hidden and shown again from its header.
  - Every cell wraps, and each criterion scored zero has its own badge, so the whole table, the
    per-row decision included, fits a 1400 px window. Phones still scroll it.
  - Track is left out when one track is chosen in the Track filter, which names it at the top of
    the page, and Latest decision when the filter is "Not yet decided". Assign reviewers leaves
    out Track the same way.
- The plugin is named in sentence case: "Conference program" (was "Conference Program").
- Markup uses Bootstrap 5 classes only; the old Bootstrap 4 names styled nothing on Moodle 5.2
  and 5.3.
- Privacy: the tables' saved sort and hidden columns are declared and exported, and uninstalling
  the plugin removes them.
- Screen readers read a title with an ampersand correctly in the row controls' labels (it was
  escaped twice).
- Tests: PHPUnit sort tests for every table, the score-sort bulk path, and the fixes above;
  Behat scenarios for sorting and hiding a decision report column and sorting the review queue.

See `changelog.md` for the full development history.
