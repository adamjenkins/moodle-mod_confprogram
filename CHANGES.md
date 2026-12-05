# Changes

## v0.1.7

Fixes from a pre-submission audit of 0.1.6. No database change.

- Privacy: a reviewer's rubric scores and remarks (stored by Moodle's advanced grading) are now
  part of their data export and are erased with their reviews, for one user, a list of users and
  a whole activity. The provider names the core grading subsystem in its metadata.
- Security: reviewer names in the "Assign reviewer" list on the Assign reviewers page are now
  escaped.
- Course reset also removes the reviewers' rubric scores and remarks, instead of leaving them
  behind without their grading instance.
- Restore keeps the phase, allocation method, reviewers needed, decisions and notification types
  within the values the forms allow, and an optional field's Display setting now follows the field
  to its restored id.
- A Resubmit decision puts an accepted or rejected submission back to "submitted" as soon as it
  is recorded, so the speaker can edit it from the resubmit link (Conference Submissions 0.1.8
  refuses an owner's edit once a submission is accepted or rejected).
- `mod/confprogram:managenotifications` now carries `RISK_SPAM` as well as `RISK_XSS`.
- The "too many texts" error of `mod_confprogram_format_rubric_text` is a translatable string.
- Each `PARAM_RAW` input and return value states why it is raw and where it is cleaned or escaped.
- First Behat feature: which Conference Program pages organisers, reviewers and students see.

See `changelog.md` for the full development history.
