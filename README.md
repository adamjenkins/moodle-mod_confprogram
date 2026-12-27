# mod_confprogram

**Conference program** (the vetting plugin) — a Moodle activity that takes submissions from [mod_confsubmissions](https://github.com/adamjenkins/moodle-mod_confsubmissions) through a reviewer workflow, then publishes the accepted programme.

*Documentation: English (this file) · [日本語](README.ja.md)*

Part of the [Conference Tools](https://github.com/adamjenkins/moodle-conference-tools) suite:

- [mod_confsubmissions](https://github.com/adamjenkins/moodle-mod_confsubmissions) — call for abstracts
- **mod_confprogram** (this plugin) — reviewer vetting + public program
- [mod_confscheduler](https://github.com/adamjenkins/moodle-mod_confscheduler) — drag-and-drop block schedule
- [mod_confcheckin](https://github.com/adamjenkins/moodle-mod_confcheckin) — tickets, badges, QR check-in

## What it does

The activity runs in two phases, switched from edit mode.

**Review phase**

- **Assign reviewers** to each submission individually, or a whole reviewer group at once in group-review mode.
- **Reviewer self-select** (the *Review allocation method* setting): reviewers pick the submissions they want from the ones that still need reviewers; a submission closes once it has the number needed (*Reviewers needed per submission*, default 2), enforced on the server. A reviewer can give back a submission they chose until they have reviewed it, and the *Default max reviews per reviewer* setting caps how many they hold.
- **No reviewing your own work**: anyone listed as a presenter on a submission (submitter, linked co-presenters, and manual co-presenters whose email matches their account) can never review it, on every allocation path and on the review page itself.
- **Review with a rubric** built on Moodle's advanced grading API, optionally **blind** (reviewer and author identities hidden from each other, including any organiser-defined submission field that might identify the author). By default only the *Manager* role bypasses blind review; grant `mod/confprogram:viewidentity` explicitly to any other role that should see identities while reviewing.
- The review page shows each submission's **presentation type** (also in blind review) and the **abstract's length**: words for English, full-width characters for Japanese, against the call's limits when set. The abstract and any long-text (textarea) fields show as paragraphs, so paragraph styles such as an accessibility line-width setting apply to them.
- An optional **overall feedback comment** box below the rubric, switched on per activity as in Assignment; presenters see it with their reviews.
- **Multilang rubrics** — rubric text written for the multilang filter shows in the reader's language on the review form, in feedback and on the rubric editor and preview pages, with a *multilang* button showing the source.
- **Mark keynotes/panels *unvetted*** to exclude them from review: they are accepted automatically and never appear in the Decision report.
- **Record decisions** — Accept / Reject / Resubmit / Waitlist — on the filterable **Decision report**, one at a time or in bulk. Its columns sort (Average highest first on the first click, ties by title) and can be hidden from their headers, and a column a filter pins to one value (Track when one track is filtered) is left out. It opens on *Not yet decided*, shows each submission's **average reviewer score**, filters by the **number of reviews**, selects all at or over a **passing grade** for a bulk decision (confirmed with the count first), **flags any criterion scored zero**, and opens each completed rubric read-only. *Resubmit* reopens the submission for a fresh round with reviewer feedback visible; a **Start a new round** link jumps straight to bulk re-assignment.
- **Every list sorts** from its column headers (review queue, Assign reviewers, Unvetted submissions, Pending notifications, the activity index), and each user's choice is kept.
- **Withdrawn submissions are out of review**: once a speaker withdraws a submission in Conference submissions, it leaves the Decision report, Assign reviewers, Unvetted submissions and every review queue, takes no reviewer or decision, and gets no pending decision email. Its reviews and decisions are kept, and the Display-phase list shows an accepted one greyed out with a *Withdrawn* badge.
- The Decision report links into `mod_confsubmissions`' editor so a viewer with *Edit any submission* can fix a submission's details without leaving the workflow.

**Display phase**

- A responsive, filterable list of accepted submissions with a **favourite** star, kept in sync with Conference scheduler's time/room and "my timetable" state. Multiple days render as a single accessible table with consistent, sensibly-proportioned column widths and date-band divider rows, collapsing to a mobile-friendly two-row layout on narrow screens. Accepts `?trackid=X` to filter to one track (the target of the scheduler's track pills).
- **Display settings** (reachable from edit mode in either phase) choose which submission fields appear in the list and in the detail modal. There, the abstract and long-text fields show as paragraphs.

**Both phases**

- **Decision notifications** email each speaker on Accept/Reject/Waitlist — but only once the instance reaches Display phase (the same embargo used for syncing status back to `mod_confsubmissions`). Templates are editable and can be switched off per activity. The email shows the template formatted (HTML, Moodle auto-format or Markdown), never as raw tags; a template saved as plain text is sent as plain text with its line breaks.
- **Backup/restore & course reset** — fully supported. Reset clears reviews (with the reviewers' rubric scores and remarks), decisions, favourites and unvetted flags and returns the instance to Review phase; display settings and templates survive.
- **Privacy** — the privacy provider exports and erases a reviewer's rubric scores and remarks with their reviews.

## Requirements

- Moodle 5.2 (`2026042000`) or later; supported on Moodle 5.2 and 5.3 (`$plugin->supported = [502, 503]`).
- mod_confsubmissions installed in the same course.

## Installation

```
git clone https://github.com/adamjenkins/moodle-mod_confprogram.git mod/confprogram
php admin/cli/upgrade.php
```

## License

GNU GPL v3 or later. See [LICENSE](LICENSE).

## Author

Adam Jenkins <adam@wisecat.net>
