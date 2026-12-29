# Changes

All notable changes of the capability scheduler (tool_capscheduler).
Versions follow [Semantic Versioning](https://semver.org/).

## 1.0.0 (2026-12-29)

First release, for Moodle 5.1 to 5.3.

### Jobs

- Jobs change the permissions of roles in course categories or courses at set times:
  allow, prevent, prohibit or inherit (remove the override).
- Targets are chosen directly, or by patterns with `*` and `?` on the ID number
  (course categories) or on the ID number and short name (courses).
- Rules per role and capability, applied to every target of the job.
- Schedule: every n days at a set time, with start and end date, or fixed run times;
  a maximum delay per job; "Run now" by hand.
- Every change of a job deactivates it until it is activated again.
- Folders, descriptions, duplicating, archiving and actions on several jobs at once.
- Export and import of jobs as a JSON file.

### Checks and notifications

- Precheck of every job: on its own page, with the pre-warning and before every run.
  Errors stop the run, warnings are shown; overlaps of targets and patterns are noted.
- Pre-warnings before scheduled runs, with the result of the precheck; on weekends and
  holidays (imported from an iCalendar file) they are sent on the working day before.
- Notifications about pre-warnings, failed, aborted or missed runs, deleted targets and
  new reverse jobs; global recipients and recipients per job.
- Jobs are deactivated automatically after a set number of failed runs in a row.

### History and undo

- History of every run with the details of each change, kept for a set time.
- Undo of a run: the permissions it changed are set back, conflicts are skipped.
- Reverse jobs: created at the first run of a job, they restore the old permissions
  at a time of their own.
- Overview of the upcoming runs of the next 7, 30 or 90 days, with the precheck of now.

### Administration

- Changes only by site administrators; the capability `tool/capscheduler:view` allows
  others to view the jobs, the history and the prechecks.
- Command line script `cli/run_job.php` to list jobs, show a precheck or run a job.
- Events for changes of jobs and for runs, a system report of the jobs, Privacy API
  (personal data are anonymised, not deleted).
- Uninstalling keeps the permissions the jobs have set.
