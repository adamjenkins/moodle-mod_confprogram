# Changelog

## [Unreleased]

### Added

- Decision report: a filter for the number of completed reviews (*Reviews, at least*). Used before *Select all over* a
  passing grade, it keeps a submission with a single high score from being accepted on that score alone.
- The *Reviews* column sorts by the number of reviews, most first on the first click.

### Fixed

- The Decision report keeps its track and decision status filters after a decision is saved, one at a time or in bulk.
  The form did not send them, so the report went back to all tracks and *Not yet decided*.

## [0.1.9] - 2026-12-16

Fixes reported by the owner after 0.1.8, and the Moodle Marketplace release workflow. No
database change. No GitHub issue or pull request was filed against this release, so no
reporter credit applies.

### Added

- `.github/workflows/moodle-release.yml`: pushing a `v*` tag publishes the release to the Moodle
  Plugins directory (the plugin was approved there on 2026-12-16). It needs the repository secret
  `MOODLE_MARKETPLACE_TOKEN`.

### Fixed

- A withdrawn submission is out of circulation (owner's report, 2026-12-14: "I see the option
  to actually make a decision on submissions that have been withdrawn ... If they're
  withdrawn, they're withdrawn. They're out."). A submission is withdrawn when Conference
  submissions sets its status to `withdrawn`. Such a submission:
  - is not listed in the Decision report, so it is in none of its filters, counts, "Select
    all over" or bulk decisions;
  - cannot be given a decision: the single and bulk decision handlers refuse it on the server;
  - is not listed on Assign reviewers (by track or among resubmissions) or on Unvetted
    submissions, and takes no reviewer or reviewer group;
  - leaves every reviewer's queue, and the review form refuses it;
  - gets no decision notification: a decision recorded before the withdrawal is kept but
    is no longer pending.

  Its reviews and decisions are kept. The Display-phase list still shows an accepted
  submission that was later withdrawn, greyed out with a "Withdrawn" badge, as before.
- Decision notification emails show formatted text, not HTML tags (owner, 2026-12-13: "I saw p
  tags and div tags ... I did not see properly formatted and rendered content"). The default
  templates and templates saved as HTML were escaped, because the text format was compared as a
  number with Moodle's `FORMAT_HTML`, which is a string. Now only a template saved as plain text
  is escaped, with its line breaks kept. Templates in HTML, Moodle auto-format or Markdown are
  rendered with `format_text()` in the activity's context. The speaker's name and the
  submission title in them are escaped once.
- A template saved with an empty body falls back to the default text as HTML, whatever format
  the empty template was saved in.
- Abstracts and long-text (textarea) submission fields show as real paragraphs, each in its own
  `<p>`, with single line breaks kept (owner, 2026-12-13). Before, each was one block with no
  paragraphs: a `<div>` of `<br>` lines on the review page, a plain `<div>` in the Display-phase
  list, and a `<dd>` in the submission detail window. So paragraph styles, such as an
  accessibility tool's line-width limit on the page, had no effect on them. The detail window
  is also shown by Conference scheduler's timetable, so it gets the paragraphs there too. The
  text is still escaped, so typed HTML shows as text.

## [0.1.8] - 2026-12-06

Sortable tables, plus fixes from the release preflight audit of 0.1.7
(`moodle-release-preflight`, 2026-12-06). No database change.

### Changed

- The plugin's name is in sentence case, as Moodle writes activity names: "Conference program"
  and "Conference programs" (it was "Conference Program"; owner, 2026-12-06). The sibling
  plugins are named the same way in the text: Conference submissions, Conference scheduler,
  Conference check-in.
- Markup uses Bootstrap 5 classes only (`me-*`, `ms-*`, `visually-hidden`, `bg-secondary`, and
  flex utilities where `form-inline` was); the Bootstrap 4 names styled nothing on Moodle 5.2
  and 5.3 (owner, 2026-12-06).
- Track is left out of the decision report and Assign reviewers only when one track is chosen in
  the Track filter, which names that track at the top of the page (owner's decision,
  2026-12-06: the rule added below stays as it is).
- Decision report (owner, 2026-12-05):
  - Click a column header to sort, ascending or descending: Title, Speakers (first speaker),
    Presentation type and Track alphabetically; Round and Average by number, with submissions
    that have no review last; Latest decision by status. The default order is unchanged.
  - Each column except the checkbox and Title can be hidden and shown again from its header.
    The sort and hidden columns are kept in the user's preferences (core `flexible_table`).
  - A column a filter pins to one value is left out: Track when one track is filtered, and
    Latest decision when the filter is "Not yet decided".
  - Every cell wraps, so the table, the per-row decision included, fits a 1400px window; each
    criterion scored zero gets its own badge, which wraps too. Phones still scroll the table.
  - Bulk select, "Select all over" and Apply to selected work on the sorted rows.
- Every list sorts from its headers, ascending and descending, kept in the user's preferences
  (owner, 2026-12-05: "Sortable columns, man. It's the way"):
  - Review queue: Pending reviews (Title, Round), Completed reviews (Title, Round, Grade,
    highest first on the first click) and the self-select list (Title, Track, Presentation type,
    Reviewers). The three sort independently.
  - Assign reviewers (Title, Track, Current reviewers by count); Track is left out when one
    track is filtered.
  - Unvetted submissions (Title, Status), Pending notifications (Title, Latest decision,
    Recipients, Day, newest first on the first click) and the course's activity index (Name,
    Phase).
  - On the decision report, Average sorts highest first on its first click, and ties go to
    the title, so the organiser can sort by score and decide down to the borderline.
  - Not sortable, on purpose: checkbox and action columns; Display settings (its rows are the
    submission form's field order, and a sort link would drop unsaved changes); a review's
    rubric table (criteria in the rubric's order); and the no-JavaScript bulk confirmation page
    (a sort link would lose the selection being confirmed).
- Test generator: `create_submission()`, and Behat's `mod_confprogram > submissions`.

### Fixed

- Privacy: the tables' saved sort and hidden columns (core `flexible_table` preferences
  `flextable_mod_confprogram-*`) are declared in the provider's metadata and exported with the
  user's preferences.
- Uninstalling the plugin removes those preferences (`db/uninstall.php`); core's uninstall
  leaves a plugin's user preferences behind.
- Screen readers read a title with an ampersand as written ("Q&A", not "Q&amp;A") in the
  aria-labels of the decision report, Assign reviewers and the review queue's buttons: the
  title was escaped twice.

## [0.1.7] - 2026-12-05

Fixes from the release preflight audit of 0.1.6
(`moodle-release-preflight`, 2026-12-05). No database change.

### Added

- First Behat feature (`tests/behat/view_and_access.feature`): an organiser reaches the Assign
  reviewers page; a reviewer sees the review queue but no organiser pages; a student sees none.
  The test generator links a new confprogram to the course's Conference Submissions activity
  when no `confsubmissionscmid` is given.

### Changed

- `mod/confprogram:managenotifications` carries `RISK_SPAM` as well as `RISK_XSS`: it composes the
  decision emails sent to every decided speaker.
- Every `PARAM_RAW` (the `format_rubric_text` input and return, the review feedback and
  notification-body editors, the `get_submission_detail` HTML) has a comment saying why it is raw
  and where the value is cleaned or escaped.

### Fixed

- Privacy: reviewers' rubric fillings (levels and remarks, core grading with itemid = review id)
  were never exported or erased. The provider now links `core_grading`, exports each review's
  filling with `\core_grading\privacy\provider::export_item_data()`, and erases it with
  `delete_instance_data()` / `delete_data_for_instances()` for one user, a userlist and a whole
  context.
- Security: `assign.php` printed reviewers' full names unescaped as `<option>` labels
  (`html_writer::select()` does not escape them); now `s()`.
- Course reset deleted `grading_instances` directly, orphaning `gradingform_rubric_fillings`; it
  now deletes through core grading, so the fillings go too.
- Restore wrote `phase`, `allocationmethod`, `reviewersneeded`, decision values and notification
  types verbatim from the backup; out-of-set values are now clamped (phase `review`, allocation
  `manual`, at least 1 reviewer) or the row is skipped.
- Restore kept `opt<field id>` Display settings with the old `confsubmissions_field` id, so the
  settings were lost in the new course; they are renamed to the restored field's id.
- `mod_confprogram_format_rubric_text` threw a literal English "Too many texts"; it is now the
  `error:toomanytexts` string.
- A Resubmit decision left the Conference Submissions status `accepted` or `rejected`, and
  mod_confsubmissions 0.1.8 refuses an owner's edit in those states (`api::is_decided()`), so the
  speaker could not edit from the resubmit link. Resubmit now sets the status back to `submitted`
  when recorded (in either phase, like its email) and in the Display-phase batch sync; a
  `withdrawn` submission is left alone.
- The latest decision of a submission (`rounds::get_latest_decision()`, `api::get_decision()`) was
  ambiguous between two decisions made in the same round and second; ties now go to the later row
  (id), as `rounds::get_latest_decisions()` already did.

## [0.1.6] - 2026-12-05

### Added

- The decision report lists each submission's speakers and presentation type after its title, and
  the title links to the submission's page (for holders of `mod/confsubmissions:viewall` who may
  see the speakers).
- "Hide authors in the decision report", a blind review setting, off by default: hides the speakers
  there from users without `mod/confprogram:viewidentity`.
- MoodleMoot Japan 2027 review changes:
  - "Review allocation method" setting: Manual (as before, the default) or Reviewer self-select.
    With self-select, the review queue lists the submissions that still need reviewers, and a
    reviewer takes one with "Review this". A submission closes once it has "Reviewers needed per
    submission" reviewers (new setting, default 2); the cap is checked on the server under a lock
    per submission and again after the insert, so two reviewers taking the last place at once
    cannot both keep it. Organisers can still assign anyone on the Assign reviewers page, where a
    self-selected reviewer is marked "(self-selected)".
  - A presenter can never review their own submission: the submitter, a speaker linked to their
    account, or a manual speaker whose email matches theirs (name-only manual speakers cannot be
    matched). Refused on self-select, on manual assignment (`api::assign_reviewer()` throws
    `error:reviewerispresenter`), left out of the queue when a reviewer group covers it, and
    refused on the review page itself.
  - Decision report: opens filtered to "Not yet decided" ("All" is still in the filter); an
    "Average" column (the mean of the reviewers' scores); a "Passing grade" box with "Select all
    over", which ticks every row whose average is at or above it; any criterion a reviewer scored
    zero is flagged on that reviewer's line ("Zero: <criterion>") and the row is highlighted; each
    reviewer's line links to the completed rubric, read-only, with every criterion's score
    (`reviewview.php`).
  - An optional overall feedback comment box at the bottom of the review form ("Overall feedback
    comment" setting, off by default), as Assignment's feedback comments; presenters see it with
    their reviews. The rubric's own "Show remarks to those being graded" option is unchanged.
  - Self-select follow-up: a reviewer can give back a submission they chose ("Give back" in
    their pending reviews) until they complete its review for the current round; it returns to
    the list, and the unfinished rubric the form created (placeholder review, incomplete grading
    instance and its fillings) is deleted. Organiser-made assignments cannot be given back.
  - The existing "Default max reviews per reviewer" (and a per-reviewer override) also caps how
    many submissions a reviewer holds in self-select: every submission in their queue counts,
    reviewed or not, whoever assigned it. At the cap the list shows its buttons disabled with a
    line saying why, and the server refuses another. 0 is still unlimited.
  - The bulk decision confirmation lists every submission it will change, with its current status
    and the new decision, then asks "Do you wish to continue?"; a long list scrolls. Singular and
    plural strings replace "1 submissions" and "decision(s)". Without JavaScript the report now
    shows the same list on a confirm page instead of applying at once.
  - New columns: `confprogram.allocationmethod`, `reviewersneeded`, `overallfeedback`;
    `confprogram_assignment.selfselected`; `confprogram_review.feedback`, `feedbackformat`. Covered
    by backup/restore and the privacy provider.

### Changed

- Unvetted submissions are accepted automatically and no longer appear in the decision report (the
  "Unvetted submissions" section added in 0.1.4 is gone, and the single-row handler refuses them).
  They count as accepted in the Display list, in Conference Scheduler's pool and chain-of-custody
  check (`api::get_decision()` returns an "accept" for them), in Conference Check-in's
  presenter-ticket eligibility, and in the status sync to Conference Submissions, without any
  decision row; so no decision notification is sent for them.

## [0.1.5] - 2026-11-23

### Added

- The review page shows the submission's presentation type (workshop, lightning talk...), in a
  blind review too, when the call has presentation types.
- Under the abstract, the review page shows its length as the submission form measures it
  (`\mod_confsubmissions\local\limits`): words for half-width (English/romaji) text, full-width
  characters for Japanese, each only when the abstract has some, with the call's limit beside it
  when one is set ("Abstract length: 230 of 250 words"), in red when over the limit.

### Fixed

- A bilingual rubric written with the multilang filter's `<span lang="..." class="multilang">`
  tags (or `{mlang}`) shows the reader's language on the review form and in the per-criterion
  feedback table, instead of the raw tags. Core's rubric renderer escapes criterion and level
  text, so `\mod_confprogram\local\rubric_text` filters it to plain text before rendering; the
  stored rubric is unchanged.
- The same multilang rubric text shows in the reader's language on core's rubric editor and preview
  pages for a Conference Program review rubric (`grade/grading/manage.php`,
  `grade/grading/form/rubric/edit.php`, `preview.php`), with a "multilang" button after it that
  shows the saved source, one row per language. In the editor only the read-only display of a cell
  changes; the text box still holds the source. Loaded by a `before_footer_html_generation` hook
  (`\mod_confprogram\hook_callbacks`, `amd/src/rubric_multilang.js`) and filtered by the new AJAX
  function `mod_confprogram_format_rubric_text`.

## [0.1.4] - 2026-11-10

### Added

- Decision report: unvetted submissions are listed in their own "Unvetted submissions" section
  (heading plus the new string `unvetteddecisions_desc`) with a per-row decision control and no
  Resubmit option, in a separate form posting to the same `decidesubmissionid` handler. The
  status and track filters apply to this section too.
- `decision_report::apply_single_decision()`: records one decision after re-checking the
  decision value and the submission's instance; it allows unvetted submissions but refuses
  Resubmit for them. `decisions.php`'s per-row handler now uses it.
  `apply_bulk_decision()` still skips unvetted ids.
- New string `reviewscoring` ("Scoring").
- New and extended PHPUnit tests for `decision_report` and the review page.

### Changed

- `review_form`: the advanced grading element is labelled with `reviewscoring` instead of
  `review`.
- `review.php`: optional field values go through `field_formatter::format_value()` (the formatter
  the Display list uses), so checkbox fields read Yes/No and date fields read as dates.
- `assign.php`: the select column is only added in group-review mode, so there is no empty
  column with a blank header otherwise.
- Strings: `startnewroundforresubmits` reworded ("Start a new round (submissions awaiting one:
  {$a})"); `defaultmaxreviews_help` no longer mentions a per-reviewer override that has no UI;
  `unvettedsubmissions_help` says where unvetted submissions get their decision.
- README: describes accepting unvetted submissions in the Decision report.

### Fixed

- Unvetted submissions could never be accepted, so they never reached the Display list or
  Conference Scheduler.

## [0.1.3] - 2026-10-21

### Added

- The camp listing now has screenshots with captions and links to the user manuals and the issue
  tracker.

### Changed

- Colours follow the Moodle Design System tokens, falling back to the Bootstrap variables and then
  the previous colours, so the programme list styles follow Moodle 5.3's dark colour mode while Moodle 5.2 looks
  unchanged.

### Fixed

- The programme list's Favourite column header no longer breaks mid-word.
- Pages no longer repeat the activity name (and, where Moodle's activity header already shows it,
  the description) under Moodle's own page header; page headings follow the activity header's
  heading level.

## [0.1.2] - 2026-10-04

### Changed

- Maturity raised from `MATURITY_ALPHA` to `MATURITY_BETA`.
- The Japanese language pack (lang/ja) is no longer included: releases ship the English strings
  only, as the Moodle Plugins directory expects. Japanese is provided through Moodle's language
  packs.
- CI: the non-blocking moodle.git `main` jobs become blocking `MOODLE_503_STABLE` jobs now that
  Moodle 5.3 is released (PHP 8.3-8.4, PostgreSQL 17, MariaDB 11.4).

### Fixed

- Checkbox and date answers to optional submission fields show as Yes/No and a date in the programme
  list and detail window, as in Conference Submissions, instead of the stored 1/0 or timestamp.

## v0.1.1

First tagged release: the in-development 0.1.0 was never tagged, so every
entry in this section ships together.

- Composer: `composer.json` now requires `moodle/composer-installer` `^1.0`
  (was `*`) and `adamjenkins/moodle-mod_confsubmissions` `^0.1`, matching the
  `mod_confsubmissions` dependency in `version.php`, so `composer require`
  pulls in the dependency too. The `moodle/moodle` constraint stays `^5.2`.
- Release infrastructure: releases are published to the camp registry by a new
  tag-triggered workflow (replacing the retired moodle.org Plugins directory
  workflow), and `.gitattributes` keeps `.github`, `.camp` and other dev files
  out of the distribution ZIP.
- Declare Moodle 5.3 support: `$plugin->supported = [502, 503]` in
  `version.php`; README Requirements updated to match.
- Boost dark colour mode (Moodle 5.3): the date-band and withdrawn-row
  backgrounds (desktop and mobile layouts; the desktop date band gains a
  subtle tertiary background in dark mode only), the muted text greys and the
  list borders now follow the colour mode instead of staying light-mode
  colours behind light text. Light mode is unchanged.
- CI: add non-blocking moodle.git `main` (5.3) jobs with PostgreSQL 17 /
  MariaDB 11.4; the MariaDB health check now uses `mariadb-admin ping`; Grunt
  does not run on `main`.

- Blind review fixes (2026-07-10, user-reported):
  - **Organiser-defined custom fields are now hidden from reviewers when
    blind review is on**, gated the same way the Speakers block already
    was (`review.php`) — previously shown unconditionally, so a field like
    "Author bio" could leak identity even with blind review enabled.
  - **`mod/confprogram:viewidentity` no longer defaults to the
    `editingteacher` archetype**, only `manager` — a reviewer given the
    `editingteacher` role (a common "co-organiser who also reviews" site
    setup) was previously silently bypassing blind review via role
    defaults regardless of the instance's `blindreview` setting. Sites
    relying on the old default should grant `viewidentity` explicitly at
    the module/course context instead.
  - Added `tests/review_page_test.php`, output-level coverage of the above
    (the existing `identity_test.php` only tested the pure helper, which
    would not have caught either issue).
  - **Upgrade step added to actually revoke the stale grant on already-
    installed sites**: removing an archetype default from `db/access.php`
    only affects fresh installs — an existing site's `role_capabilities`
    row for `editingteacher` (set by the old default at install time) is
    never touched by Moodle's own capability sync on upgrade, so the fix
    above would otherwise silently do nothing on any site that installed
    this plugin before today. `db/upgrade.php`'s 2026071000 step calls
    `unassign_capability()` explicitly. Caught by real browser verification
    against an already-provisioned test site, not by PHPUnit (which always
    starts from a fresh install, masking exactly this class of bug).

- Notifications overhaul + modal fix (2026-07-09, user-requested):
  - **`notificationsenabled` now defaults to off** for newly created
    instances (existing instances are untouched by the upgrade step).
  - **Per-decision notification templates.** `confprogram_notiftemplate` was
    already schema-ready for more than one row per instance; `notifier.php`
    now looks up a template per decision type (`accept`/`reject`/
    `waitlist`/`resubmit`) instead of one shared `decision` template, and
    `notifications.php`/`notiftemplate_form.php` are tab-routed per type
    (mirroring `mod_confsubmissions`'s existing pattern). Each type ships
    its own default subject/body describing what happens next (accept:
    claim a presenter ticket promptly; reject: polite closure; waitlist:
    check back later; resubmit: a `[[feedbackurl]]` link to `feedback.php`).
  - **Resubmit is now a notifiable decision and sends immediately**, not
    deferred to Display phase — `feedback.php` (where the link in the
    resubmit email sends the submitter) only works during Review phase, so
    deferring would ship a dead link. Because this is a real, immediate
    send, both the per-row "Save decision" button and the bulk-apply
    toolbar now show a confirmation dialog (naming the immediate email)
    before recording a resubmit decision, with a chance to cancel.
  - **Phase-change no longer auto-sends notifications.** Switching to
    Display phase used to trigger `send_pending_decision_notifications()`
    automatically; that call is removed from `view.php`'s phase-toggle
    handler. A new **Send pending notifications** button (with a live
    pending count) on the organiser `view.php` page triggers it manually
    instead, via a new `mod_confprogram_send_pending_notifications` AJAX
    external function.
  - **New "Pending notifications" page** (`pending_notifications.php`,
    `mod/confprogram:managenotifications`) lists every queued-but-unsent
    decision with a per-row **Dismiss**, which marks it `superseded` (never
    sent, decision record itself untouched) without needing to wait for a
    send.
  - **Fixed: more than one unsent decision could queue per submission.**
    E.g. waitlist then later accept on the same submission would previously
    send both emails. `confprogram_decision` gained a `superseded` column,
    set at write time in `api::record_decision()` whenever a newer decision
    is recorded for the same submission — `send_pending_decision_notifications()`,
    `count_pending_notifications()`, and the new pending page all share one
    `get_pending_decisions()` query (`notifiedtime = 0 AND superseded = 0`).
    Upgrade step `2026070902` backfills existing installs, marking every
    row but the newest unsent one per submission as superseded.
  - **Presentation-detail modal no longer truncates a long title.** Core's
    `modal.mustache` hard-codes `.text-truncate` on the title; the modal is
    now created with a scoped `templateContext.classes`, with a matching
    CSS override in `styles.css` so the title wraps instead of ellipsizing.
- Review fixes (2026-07-09, from the four-plugin FABLE.md review — see the
  coordination repo):
  - **Critical: `displaysettings.php` could never save** — its form posted to a
    query-stripped URL with no hidden `id` field, so every save died on
    `required_param('id')`. Reproduced live before fixing; the hidden field is
    now emitted alongside `sesskey`. The page's per-row checkboxes also gained
    aria-labels (they had empty visible labels).
  - **Display-phase list no longer scales queries with rows** — the public
    accepted-submissions list previously issued one latest-decision query per
    submission, a duplicate schedule fetch per row, one `is_favourited()` per
    row, one track query per row, and one optional-field-values query per row
    per configured field. Now: a bulk `rounds::get_latest_decisions()`, the
    already-attached `$row->schedule`, one `get_favourites()` call, and a new
    `field_formatter::preload_for_submissions()` request cache backed by
    `mod_confsubmissions`' new bulk read API. Single-submission callers (the
    detail modal) are unchanged — every accessor falls back to its original
    query when the cache is cold.
  - **New `submissionid` indexes on `confprogram_favourite`/`confprogram_unvetted`**
    (install.xml + upgrade step `2026070900`): `is_favourited()`,
    `count_favourites()` and `is_unvetted()` filter by `submissionid` without
    `confprogram`, which the existing unique keys' leading column cannot serve —
    every call was a table scan, and `count_favourites()` runs per scheduled
    slot in `mod_confscheduler`'s overbooking warning. Also added a bulk
    `api::count_favourites_for_submissions()` for that consumer.
  - **Day-band headings no longer skew a day for users west of the server** —
    group labels (and the day-selector options, and `default_day_key()`) now
    format a real timestamp from the group's own rows instead of re-parsing the
    user-timezone group key with server-timezone `strtotime()`.
  - **`feedback.php` rendering no longer writes to the database** —
    `review_display` called `get_or_create_instance()` unguarded, which INSERTs
    an orphan INCOMPLETE `grading_instances` row exactly when the review's
    (id, raterid, itemid) triple no longer matches; a side-effect-free
    `record_exists()` check now runs first.
  - **GDPR erasure of a decider no longer empties the accepted programme** —
    `confprogram_decision.decidedby` and `confprogram_unvetted.setby` are now
    anonymised (set to 0) instead of the rows being deleted, matching core's
    convention for shared workflow records; genuinely personal rows (reviews,
    assignments, favourites, reviewermax) are still deleted. All three privacy
    delete methods also gained the missing `$cm` false-guard, and the provider
    now has real behavioural tests (`tests/privacy/provider_test.php`) — it had
    regressed once before (`confprogram_review`) with only interface-existence
    coverage.
  - **Restore skips an assignment whose reviewer AND group are both unmappable**
    instead of inserting a row violating the "exactly one is set" invariant.
  - **Escaping fixes**: `fullname()` now escaped in `review_display`'s reviewer
    heading and `review.php`'s speaker line (`html_writer::tag()` does not
    escape); decision-notification subjects no longer carry HTML entities for
    names like "D'Arcy" (raw vs escaped placeholder contexts, escaped once per
    output format).
  - **Smaller items**: decision redirects keep the active track/status filters
    (`$decisionsreturnurl`); per-row selects on `assign.php`/`decisions.php`
    carry aria-labels naming their submission; `$_SERVER['REQUEST_METHOD']`
    checks replaced with `data_submitted()`; unused `reviewer` lang string
    removed (en/ja); external tests now validate return structures via
    `clean_returnvalue()`.
- User request (2026-07-08): reworked the Display-phase "Accepted
  submissions" list's "All days" view. It previously rendered one
  independent `<table>` per day (a heading + a fresh table each time), so
  two days with differently-lengthed cell content ended up with visibly
  different column widths -- "fixed" in an earlier pass with
  `table-layout: fixed`, which forced every column to the SAME width
  regardless of role (e.g. the one-character Favourite column as wide as
  Title), a different but equally wrong result. Replaced with a single
  merged "table" spanning every day at once, built from styled `<div>`s
  with explicit `role="table"/"row"/"columnheader"/"cell"/"rowheader"` (the
  WAI-ARIA APG "table" pattern) instead of a real `<table>`: a full-width
  "date band" row (`role="rowheader"`) now marks each day change instead of
  a separate heading + table, and every column gets an explicit,
  role-appropriate width (title widest, favourite narrowest) via one shared
  `grid-template-columns` value, so widths are consistent by construction.
  The `<div>`-based approach (rather than a real `<table>`) is specifically
  so the mobile breakpoint can collapse each item's fields into exactly two
  rows via CSS Grid's `grid-auto-flow: column`, which auto-distributes
  however many organiser-configured fields exist into two rows with no
  hardcoded field-pairing -- something a real `<table>` can't do at a
  breakpoint without knowing the field count in advance. Verified via
  Playwright: correct ARIA role counts, proportionate columns and date
  bands on desktop, 2-row auto-flow per item on mobile, single-day view
  unaffected (no date band), and the favourite-toggle AJAX/submission-detail
  modal both still work with the new markup.
- User request (2026-07-07): the Decision report's Title cell now shows an
  "Edit" link into `mod_confsubmissions`'s `edit.php` for anyone holding
  that plugin's new `mod/confsubmissions:editany` capability (granted by
  default to `editingteacher`/`manager` -- see that plugin's own
  changelog). Saving or cancelling returns to the Decision report with
  whatever track/decision-status filter was active, via `edit.php`'s new
  `returnurl` param. No other confprogram page changes.
- User request (2026-07-06): added `composer.json` so the plugin can be
  published on Packagist per the
  [Moodle Composer guide](https://moodledev.io/docs/5.2/guides/composer) --
  `moodle-mod` type, requires `moodle/moodle:^5.2` (matching this plugin's own
  `version.php` floor) and `moodle/composer-installer`. Also fixed the CI
  matrix: the push-triggered job was testing `MOODLE_500_STABLE`/
  `MOODLE_501_STABLE` alongside `MOODLE_502_STABLE`, but `version.php` has
  always required 5.2, so those older branches could never actually install
  the plugin -- narrowed to `MOODLE_502_STABLE` only, matching the PR matrix.
- User request (2026-07-06): redesign the Decision report as a filterable,
  bulk-capable table. `decisions.php` is rewritten from per-submission cards
  into a single `html_table` with track and decision-status filters (a plain
  GET form, matching `assign.php`'s existing track-filter pattern) and a
  row-checkbox column for bulk decisions -- pick a decision from a toolbar
  dropdown, select any number of rows (or use a header "select all"
  checkbox), and apply it to the whole batch in one POST, gated behind a
  confirm dialog naming the chosen decision and how many submissions it will
  touch. That confirm/select-all behaviour lives in a new
  `amd/src/decisions.js` -- this plugin's first AMD module, everything else
  here being plain server-rendered forms. Per-row single-decision controls
  remain alongside the bulk toolbar for one-at-a-time use. All the new
  server-side decorating/filtering/bulk-apply logic lives in a new
  `classes/local/decision_report.php` (`decorate_submissions()`,
  `filter_by_decision_status()`, `filter_resubmitted()`,
  `apply_bulk_decision()`), covered by 12 new tests in
  `tests/local/decision_report_test.php`.

  The report's old per-row "start new review round" navigation (one link per
  resubmitted submission) is replaced by a single bulk "Start a new round"
  link, shown only when at least one resubmit-decided submission exists. It
  lands on `assign.php`'s existing bulk-assign checkboxes via a new
  `?resubmitted=1` filter mode, pre-filtered to every resubmit-decided
  submission at once -- using the same `decision_report::filter_resubmitted()`
  shared by both pages.

  Two real bugs found and fixed along the way:

  1. **Silent "All tracks" filter bug**: `optional_param('trackid', '',
     PARAM_INT)` coerces an empty GET value -- present whenever the filter
     form is submitted at all, even with "All tracks" selected -- to `0`,
     not `''`; a strict `!== ''` guard then treated that coerced `0` as a
     real filter, producing `WHERE trackid = 0` and silently emptying the
     whole table. Fixed in `decisions.php` with a truthy check in place of
     the strict-empty-string check, and, since `assign.php`'s pre-existing
     track filter had the exact same bug (same `optional_param()` call,
     same strict guard), fixed there too opportunistically in the same
     pass.
  2. **Accessibility findings from a `moodle-reviewer` pass**: two Medium
     issues, both fixed -- the bulk-decision `<select>` had no persistent
     accessible name once a real option was chosen (its only label was the
     placeholder option text), fixed with a visually-hidden `<label>`; and
     the per-row checkboxes had no `aria-label` distinguishing one row from
     another for screen-reader table navigation, fixed with one built from
     each submission's title. A related Low finding was also fixed:
     `decisions.js`'s bulk-decision `<select>` lookup had no null-guard,
     inconsistent with the apply-button check three lines above it.

  12 new tests in `decision_report_test.php`, 90/90 PHPUnit passing (full
  suite), phpcs/moodlecheck clean, all behaviour independently re-verified
  live via Playwright.

- Bug-fix round (2026-07-06): three user-reported bugs, all root-caused before
  fixing and independently re-verified live.
  1. **Numeric submit buttons instead of language strings**: five
     `<input type="submit">` buttons in `assign.php` (remove-assignment,
     assign-individual, assign-group) and `unvetted.php` (mark/unmark unvetted)
     used the row's own id as their `value` attribute -- for a submit input,
     `value` is both the submitted data AND the visible label, so the button
     literally displayed a number. Fixed by converting all five to
     `<button type="submit" name="X" value="$id">{{label}}</button>`, which lets
     the submitted value and the displayed label differ; no POST-handling logic
     changed. New `assigngroup` lang string (EN+JA), the only one of the five
     without an existing short string to reuse.
  2. **`review.php` crashed on both Cancel and a successful Submit** (reproduced
     live with a full stack trace via Playwright): `echo $OUTPUT->header()` and
     page rendering happened before the review form's `is_cancelled()`/
     `get_data()` checks and their `redirect()` calls. `redirect()` cannot
     perform a real HTTP redirect once output has started, so it fatally erred
     with "You should really redirect before you start page output". Fixed by
     moving all cancel/submit/redirect handling above the `header()` call,
     matching the pattern every sibling page in this plugin (`assign.php`,
     `decisions.php`, `unvetted.php`) already used.
  3. **Track colour never reached a "pill" badge anywhere in this plugin** --
     track was plain text everywhere (the Display-phase list, the submission
     detail modal, `review.php`, `assign.php`). New
     `field_formatter::get_track_pill_html()` renders a coloured pill (mirroring
     `mod_confscheduler`'s identical `.mod_confscheduler-track-pill` visual
     language via a new `.mod_confprogram-track-pill` class), deliberately
     separate from `format_value('track', ...)` since that method's contract is
     "never returns HTML" (both the list and the modal escape its output) --
     the fix follows the exact precedent already used for the `title` field:
     excluded from the generic per-field loop, rendered in its own dedicated
     slot, still gated by the same show-in-list/show-in-modal visibility
     setting.
  - 78/78 PHPUnit passing (was 74, +4 new), phpcs/moodlecheck clean, all four
    fixes independently re-verified live via Playwright.

- User request (2026-07-06): "Also make sure backup/restore/reset all works fine
  with all plugins." `FEATURE_BACKUP_MOODLE2` flipped to true; new
  `backup/moodle2/*.php` step classes cover every table. Also correctly declares
  `FEATURE_ADVANCED_GRADING` (this plugin always used core's Advanced Grading API
  for rubric reviews, just never declared the feature) plus a new
  `classes/grades/gradeitems.php` implementing core's `itemnumber_mapping`/
  `advancedgrading_mapping` interfaces -- required for `\grading_manager` to
  discover this plugin's `'review'` gradable area at all (discovered live: without
  it, `get_available_areas()` returns null and core call sites like
  `course/modlib.php` `foreach()` over it). Cross-activity references
  (`confsubmissionscmid`, every `submissionid` column, and a review's
  `gradinginstanceid`) are resolved in `after_restore()`, since restore order
  across activities in the same course backup is not guaranteed until every
  activity's main structure step has completed. Also fixed, found while building
  this: `confprogram_delete_instance()` was missing `confprogram_review`/
  `confprogram_notiftemplate` cleanup. New `confprogram_reset_userdata()`/
  `_reset_course_form_definition()`/`_defaults()`: course reset deletes all
  reviewer assignments, reviews, decisions, favourites, and unvetted flags,
  switches phase back to Review, and clears this instance's `grading_instances`
  rows (best-effort -- see README's "Architecture notes" for what's traded off);
  Display-phase field settings and notification templates survive a reset
  unchanged. Verified with a real `backup_controller`/`restore_controller` cycle
  (`tests/backup/restore_confprogram_test.php`), including a genuine rubric
  grading instance round-trip, not just a unit test of the stepslib classes.
  74/74 PHPUnit passing (was 72, +2 new), phpcs/moodlecheck clean, EN/JA lang
  parity verified (142/142 keys).
- moodle-reviewer findings (2026-07-06), two fixes:
  1. `notifications.php`'s master-switch checkbox save did not flush any
     backlog of decisions that had been skipped while notifications were
     disabled -- only `view.php`'s Review-to-Display phase-toggle handler ever
     called `api::send_pending_decision_notifications()`. An instance already
     in Display phase with notifications re-enabled via `notifications.php`
     alone would leave its pending decisions stuck indefinitely (no automatic
     re-delivery). Fixed by calling `send_pending_decision_notifications()`
     from `notifications.php` itself when the switch is (re-)enabled while the
     instance is already in Display phase.
  2. `classes/local/notifier.php`'s `notify_decision()` interpolated a
     recipient's `fullname()` value unescaped into an HTML-format notification
     body (same gap found and fixed in the sibling `mod_confsubmissions` and
     `mod_confscheduler` notifiers in the same pass) -- fixed with
     `format_string()`, matching the escaping already applied to
     `submissiontitle`/`coursename`.
  3. `classes/privacy/provider.php` declared `confprogram_decision.notifiedtime`
     in `get_metadata()` but never included it in `export_user_data()`'s
     `decisions_made` export -- an inconsistent middle state. Resolved by
     removing the declaration (it is an operational dispatch record, not
     personal data about the decision, matching the existing
     `confprogram_notiftemplate` exclusion already documented in this class);
     the now-unused `privacy:metadata:confprogram_decision:notifiedtime` lang
     string was removed from both en/ja (141 -> 140/140 keys, verified in
     parity).
  72/72 PHPUnit passing, phpcs/moodlecheck clean.
- User request (2026-07-06): "Each of the four plugins should have a
  notifications master switch to disable all notifications generated by
  that plugin." New `confprogram.notificationsenabled` (default 1,
  enabled) checkbox on the existing notifications.php template screen.
  `notifier::notify_decision()` now returns a bool (true only if a send was
  actually attempted); `api::record_decision()` and
  `api::send_pending_decision_notifications()` only mark a decision's
  `notifiedtime` when it returns true, so a decision made while
  notifications are disabled is never silently marked "notified" without
  actually being sent -- a later re-enable still delivers it via the
  existing pending-notification batch path. 72/72 PHPUnit passing (was
  71), phpcs/moodlecheck clean, EN/JA lang parity verified (141/141 keys).
- Added `api::count_favourites()`, the total number of users who have
  favourited a submission (not instance-scoped, matching `is_favourited()`'s
  own existing signature/known limitation). Consumed by
  `mod_confscheduler`'s new room-capacity overbooking warning (user request,
  2026-07-05) -- see that plugin's own changelog for the full feature. 71/71
  PHPUnit passing (was 70).
- User feedback (2026-07-05): "on the submission being accepted, rejected, or
  waitlisted" a notification should be sent to every presenter. Added a
  decision notification, sent via Moodle's own core notification system
  (email on by default) to every real (userid-backed) speaker on a
  submission -- but, per an explicit follow-up confirmation, only once this
  instance reaches the Display phase, the same embargo
  `confsubmissions_submission.status` syncing already respects. A decision
  recorded while already in Display phase notifies immediately
  (`record_decision()`); one made during Review phase is deferred (new
  `confprogram_decision.notifiedtime` column tracks this) and sent in one
  batch, alongside the existing status sync, the moment the instance switches
  to Display (`api::send_pending_decision_notifications()`, called from
  `view.php`'s phase-toggle handler). Each individual decision is its own
  notifiable event: a submission waitlisted then later accepted generates two
  separate notifications, not just one for the final state. `'resubmit'`
  decisions are deliberately excluded (the request named only "accepted,
  rejected, or waitlisted"). Organiser-editable template
  (`notifications.php`, new `confprogram_notiftemplate` table,
  `mod/confprogram:managenotifications` capability), mirroring
  `mod_confsubmissions`'s own notification-template pattern.
  **Bug caught and fixed live** (a real 500 on the actual "Switch to Display
  phase" button, not just a theoretical risk): `message_send()` failing (e.g.
  this environment's missing `sendmail` binary) could throw an uncaught
  exception from inside `view.php`'s phase-toggle handler, which must not
  emit any output/throw before its own `redirect()` call -- fixed by wrapping
  `message_send()` in a try/catch in both this plugin's and
  `mod_confsubmissions`'s notifier, so a best-effort notification failing to
  send can never break the real action (a decision, a submission, a
  withdrawal) that triggered it. 70/70 PHPUnit passing (was 64, plus 1
  pre-existing unrelated skip), phpcs/moodlecheck clean, EN/JA lang parity
  verified (139/139 keys), live-verified end-to-end via Playwright and a
  direct DB check: a decision recorded in Review phase correctly deferred,
  then correctly notified (and `notifiedtime` set) the instant Display phase
  began.
- Added a Japanese (`lang/ja/confprogram.php`) language pack, translating every
  string in `lang/en/confprogram.php` (verified live: every key present in both,
  no extras or omissions on either side).
- **Bug fix** (user feedback, 2026-07-05): "the status of a submission in
  confsubmissions doesn't appear to be updated when it gets accepted or rejected."
  Confirmed: `record_decision()` only ever wrote to `confprogram_decision`, never
  back to `mod_confsubmissions`'s own `confsubmissions_submission.status` — so a
  submitter's own "my submissions" view always showed "Submitted", regardless of any
  decision. Fixed with a new `mod_confsubmissions\api::set_status()` call, but
  **carefully phase-gated, not unconditional**: syncing status the moment a decision
  is recorded would leak an Accept/Reject decision to the submitter during Review
  phase, before an organiser switches to Display — exactly the embargo this project's
  Display-phase gating exists to enforce (see `RELATIONS.md`). `record_decision()`
  now only syncs immediately if the instance is already in Display phase; a decision
  recorded during Review phase is synced later, in one batch, by a new
  `api::sync_submission_statuses_to_confsubmissions()`, called from `view.php`'s
  phase-toggle handler exactly when switching Review → Display. Waitlist/Resubmit
  decisions deliberately don't change status yet — `mod_confsubmissions` has no
  corresponding status value for either (only submitted/accepted/rejected), and this
  fix specifically targets the reported accepted/rejected case. New tests cover: no
  leak during Review phase, immediate sync during Display phase, waitlist/resubmit
  leaving status untouched, latest-decision-wins across multiple rounds, and
  instance-scoping (one confprogram instance's sync never touches a submission only
  decided by a different instance). **Also added a one-time `db/upgrade.php` backfill
  step** (`2026070502`): confirmed live on the demo site itself that this exact bug had
  already left real submissions stuck at `status = 'submitted'` despite an Accept
  decision in a confprogram instance already sitting in Display phase — the
  forward-looking fix above does nothing for that already-existing case (it only hooks
  the moment a decision is recorded and the moment phase switches), so the upgrade step
  runs `sync_submission_statuses_to_confsubmissions()` once for every confprogram
  instance already in Display phase, backfilling exactly this situation.
- **Critical fix** (found via live bug-hunt testing, 2026-07-05): the Display-phase
  accepted-submissions list, its AJAX detail modal, and the review page all fatally
  errored (`Call to undefined method mod_confsubmissions\api::get_enabled_fieldnames()`)
  on any site where the linked `mod_confsubmissions` instance uses its (now-only)
  dynamic, organiser-defined optional-field system -- that method was removed when
  `mod_confsubmissions` migrated off the old fixed three-checkbox model, and this
  plugin was never updated to match, a cross-plugin contract break of exactly the
  kind `RELATIONS.md` warns about. Fixed by reworking `classes/local/field_settings.php`
  and `classes/local/field_formatter.php` to key optional fields by their
  `confsubmissions_field` id (`field_settings::OPTIONAL_FIELD_PREFIX . $fieldid`, e.g.
  `'opt5'`) instead of by name -- a field's organiser-chosen name is now free text, not
  a fixed, unique, lang-string-backed vocabulary, so it can no longer double as a
  stable key. `field_formatter::get_label()` now uses the field's own name directly as
  its label (instead of a `get_string('field_' . $fieldname, ...)` lookup that could
  never have resolved for an arbitrary organiser-typed name) and falls back to a new
  `deletedfield` string if the field has since been deleted. `review.php`'s own
  optional-field rendering loop (which called the same removed method directly, plus
  had an independent second bug reading submitted values by the wrong array key) was
  fixed the same way. This subsystem had zero PHPUnit coverage before this fix --
  `tests/local/field_settings_test.php` and `tests/local/field_formatter_test.php`
  are new. **`moodle-reviewer` caught a real High-severity follow-on bug in the fix
  itself**: a confprogram instance that had already saved `displaysettings.php`
  *before* its linked `mod_confsubmissions` instance migrated has leftover
  `confprogram_fieldsetting` rows keyed by the old raw field names, which no longer
  match anything -- left in place, these are not harmlessly ignored, they'd silently
  hide every optional field an organiser had previously made visible (since "this
  instance has any fieldsetting row" flips `get_settings_with_defaults()`'s default
  from "show" to "hide" for anything unmatched). Fixed with a new `db/upgrade.php`
  step (`2026070305`) that deletes exactly those stale rows, restoring the documented
  fresh-instance defaults instead of a silent regression.
- Revision round 1 (small, narrowly-scoped addition requested by
  `mod_confscheduler`, 2026-07-03): the Display-phase accepted-submissions
  list (`view.php`) now accepts an optional `?trackid=X` query parameter,
  following the exact pattern its existing `day` parameter already uses --
  it only narrows the already-instance-scoped list via a new, unit-tested
  `display_list::filter_by_track()`. Since a trackid (like a submissionid)
  is a globally-unique id, not scoped per course, an invalid or
  foreign-course trackid is verified against `mod_confsubmissions\api::get_tracks()`
  (itself instance-scoped) and silently ignored (falls back to "no filter")
  rather than trusted -- this matters specifically because the matched
  track's name is echoed back on the page as a "filtered by track: X"
  indicator, so an unverified id could otherwise leak another course's
  track name. No existing capability/phase-embargo check in this file was
  weakened; this is purely a new filter on top of the same already-reviewed
  code path. `mod_confscheduler`'s track pill badges link here with the new
  parameter -- see that plugin's own changelog entry for the full feature.
- Initial scaffold: schema (assignments, reviewer-max overrides, decisions,
  favourites, unvetted flags, display-phase field settings), capabilities,
  full privacy provider, and a `classes/api.php` integration surface.
- Added `confprogram_review` table to persist per-reviewer rubric scores.
- Review Phase: reviewer/reviewer-group assignment (`assign.php`), a rubric
  review screen built on Moodle's core advanced grading API (`review.php`),
  blind review (submitter/reviewer identity hiding), an unvetted-submission
  flag exempting panels/keynotes from review (`unvetted.php`), a decision
  report with Accept/Reject/Resubmit/Waitlist (`decisions.php`), and a
  resubmission flow showing feedback and linking back to
  `mod_confsubmissions`'s edit form (`feedback.php`).
- Security fixes from review: instance-scoped every cross-plugin
  `submissionid` lookup (was previously trusted unchecked in several write
  paths, a cross-course IDOR), scoped `unassign()` deletion to its own
  confprogram instance, reordered the unvetted/assignment checks in
  `review.php` to close a status-enumeration oracle, moved phase gates
  above POST handling so assignments/decisions/unvetted flags can no longer
  be mutated after switching to Display phase, and server-validated
  `confsubmissionscmid` in the settings form.
- Fixed a real Moodle-core-adjacent bug: the "grading" form element's base
  class was never loaded when it was the very first element added to a
  form (core's own usage always incidentally loads it via an earlier
  element); added an explicit `require_once` with a comment explaining why.
- Display Phase: phase switch (edit mode), a per-field list/modal
  visibility matrix (`displaysettings.php`), a responsive accepted-
  submissions list with a day selector, an AJAX detail modal, and an AJAX
  favourite-star toggle. Includes a soft, defensively-detected integration
  point (`classes/local/schedule_info.php`) for a future `mod_confscheduler`
  plugin's time/room data, and the `api::add_favourite()`/`remove_favourite()`
  write-side contract that plugin will call directly.
- Security fixes from review: added the missing `db/upgrade.php` step for
  the two new Display-phase tables (a real site upgrading from the Review-
  phase release would otherwise hit "table does not exist" errors), added
  phase-embargo enforcement to both AJAX endpoints (`get_submission_detail`,
  `toggle_favourite` — previously enforced only in `view.php`'s rendering,
  so a guessed `submissionid` could probe accept-decision state before an
  instance was switched to Display phase), and fixed a double-HTML-escaping
  bug in `field_formatter::format_value()`'s track/speaker-name branches.
