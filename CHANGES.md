# Changes

## v0.1.6

- Reviewer self-select: a new "Review allocation method" setting (Manual, the default, or Reviewer
  self-select). With self-select, reviewers pick submissions that still need reviewers from their
  review queue, up to "Reviewers needed per submission" (default 2) each. A reviewer can give back a
  submission they chose until they complete its review; the unfinished rubric is deleted.
- "Default max reviews per reviewer" (and a per-reviewer override) also caps how many submissions a
  reviewer holds in self-select. At the cap the buttons are disabled with a line saying why, and the
  server refuses another. 0 is unlimited.
- A presenter can never review their own submission (submitter, linked speaker, or a speaker whose
  email matches theirs): refused on self-select, on manual assignment and on the review page.
- Decision report: opens on "Not yet decided"; lists each submission's speakers and presentation
  type, with the title linking to the submission; an "Average" column; "Select all over" a passing
  grade; a zero score on any criterion is flagged and the row highlighted; each reviewer's line
  links to the completed rubric, read-only.
- The bulk decision confirmation lists every submission with its current status and the new
  decision, then asks "Do you wish to continue?". Without JavaScript a confirm page shows the same
  list instead of applying at once.
- New blind review option "Hide authors in the decision report", off by default.
- Optional overall feedback comment at the bottom of the review form (off by default); presenters
  see it with their reviews.
- Unvetted submissions are accepted automatically, with no decision row and no decision
  notification, and no longer appear in the decision report.
- New database columns (upgrade step included), covered by backup/restore and the privacy provider.

See `changelog.md` for the full development history.
