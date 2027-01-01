# Changelog

## 0.1.1 (2027-01-01)

- Fixed (#1): the saved work and the settings of the exercise reach JavaScript as data attributes of the element, not as js_call_amd arguments, which Moodle limits to 1024 characters. A developer debugging notice on the submission pages is gone.

## 0.1.0 (2026-12-15)

- First release: GEAR 3D as an assignment submission type. Students place pins and explanations on a 3D model directly in the assignment.
- The teacher opens every submission in the Moodle grader next to the rubric and the feedback.
- Settings of the assignment: choose the 3D model and an optional animation clip.
- Backup and restore, the Privacy API (export and deletion), copy of a submission, remove and delete of an assignment.
- Strings in English, Serbian Latin and Serbian Cyrillic.
- Requires mod_gear 2026121300 and filter_gear 2026121300.
