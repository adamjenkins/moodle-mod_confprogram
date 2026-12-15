# Changes

## v0.1.9

Fixes after 0.1.8. No database change.

- Withdrawn submissions are out of circulation. Once a speaker withdraws a submission in
  Conference submissions:
  - it leaves the Decision report (its filters, counts, "Select all over" and bulk decisions),
    Assign reviewers, Unvetted submissions and every reviewer's queue;
  - it cannot be reviewed, given a reviewer or reviewer group, or decided, even by a crafted
    request;
  - a decision recorded before the withdrawal is no longer sent to the speaker.

  Its reviews and decisions are kept. The Display-phase list still shows an accepted
  submission that was later withdrawn, greyed out with a "Withdrawn" badge.
- Decision notification emails show formatted text, not HTML tags. Templates in HTML, Moodle
  auto-format or Markdown are rendered as HTML in the activity's context. A template saved as
  plain text is sent as plain text with its line breaks. A template with an empty body falls
  back to the default text.
- Abstracts and long-text submission fields show as real paragraphs, each in its own `<p>`, on
  the review page, in the Display-phase list and in the submission detail window (also used by
  Conference scheduler's timetable). Paragraph styles, such as an accessibility line-width
  setting, now apply to them. Typed HTML is still shown as text.
- Releases are published to the Moodle Plugins directory from the repository's version tags.
- Tests: PHPUnit tests for each fix, each seen failing on the unfixed code first.
