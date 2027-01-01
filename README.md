# Capability scheduler (tool_capscheduler)

Changes the permissions of roles in course categories and courses at set times.

A typical use: from a set date on, students may no longer unenrol themselves from the
courses of a semester (`enrol/self:unenrolself` = prohibit). Instead of changing the
permissions of every category by hand on that day, a job does it at the planned time,
checks beforehand whether everything is in order, logs every change and can undo it.

## Requirements

- Moodle 5.1 to 5.3
- PostgreSQL, MySQL or MariaDB. Microsoft SQL Server is not tested.
- Cron must run, as the jobs are run by a scheduled task.

## Installation

1. Copy the plugin to `public/admin/tool/capscheduler` of your Moodle site,
   or install it from the Moodle plugins directory.
2. Log in as site administrator and finish the installation under
   *Site administration › Notifications*.
3. Check the settings under *Site administration › Plugins › Admin tools ›
   Capability scheduler › Settings*.

## Usage

All pages are under *Site administration › Plugins › Admin tools › Capability scheduler*.

### Jobs

A job consists of:

- **Targets**: the course categories or courses it changes. They are chosen directly, or
  by patterns with `*` (any characters) and `?` (one character), e.g. `SMSB-WiSe26*`.
  Patterns are compared with the ID number of course categories, or with the ID number
  and short name of courses. The precheck shows which targets a pattern finds now.
- **Rules**: per role, the capabilities and the permission to set: allow, prevent,
  prohibit, or inherit to remove an override.
- **Schedule**: every n days at a set time, with start and end date, or fixed run times.
  A maximum delay sets how late a run may start, e.g. if cron did not run.

Every change of a job deactivates it. It runs only after it has been activated again,
so no change goes into effect unchecked.

### Precheck and activation

The precheck lists, for every target, role and capability, the current and the new
permission, with errors and warnings, e.g. for a target that no longer exists or a
pattern that finds nothing. A job can be activated when it has
targets, rules and an upcoming run. Errors stop a run; warnings do not.

### Notifications and pre-warnings

Before a scheduled run, a pre-warning with the result of the precheck can be sent. On
weekends and on holidays it is sent on the working day before. Holidays are imported
from an iCalendar file (`.ics`) under *Holidays* and can be switched off one by one.

Notifications are also sent about failed, aborted or missed runs, about deleted targets
and about new reverse jobs. They go to the global recipients from the settings, and per
job to further persons or to other persons instead.

### Runs, history and undo

- *Run now* runs a job at once, also an inactive one.
- The *history* of a job lists its runs with the details of every change.
- A run can be **undone**: the permissions it changed are set back to their old values.
  Permissions that have been changed since are skipped.
- A **reverse job** is created at the first run of a job, if the job asks for it. It
  restores the old permissions at a time of its own, e.g. at the end of the semester.
- *Upcoming runs* lists the runs of the next 7, 30 or 90 days, with the precheck of now.

### More

- Folders, descriptions, duplicating, archiving and actions on several jobs at once.
- Export and import of jobs as a JSON file, e.g. to move them to another site.

## Settings

| Setting | Purpose |
|---|---|
| Maximum delay | How late a scheduled run may start; jobs can set their own value. |
| Deactivate after failures | Number of failed runs in a row after which a job is deactivated (0 = never). |
| Clean up deleted targets automatically | Remove targets from jobs when their category or course is deleted. |
| Notification recipients | Site administrators who get the notifications (none = all). |
| Send pre-warnings, Pre-warning lead time | Whether and how long before a run a pre-warning is sent. |
| Keep change details for | How long the details of the runs are kept; the runs themselves stay. |
| Rows in expanded details | How many rows are shown when details are expanded, e.g. in the history. |

## Permissions

- Only **site administrators** can change, activate, run or undo jobs.
- The capability `tool/capscheduler:view` (system context) lets other users view the
  jobs, the history, the prechecks and the upcoming runs, and export jobs.

## Security notes

- **Patterns for courses** compare with the short name or the ID number of the courses.
  By default, teachers can change both for their own courses
  (`moodle/course:changeshortname`, `moodle/course:changeidnumber`), and so can decide
  whether a pattern finds their course. Where this must not happen, select the courses
  directly, use a job for course categories (only managers can change their ID numbers),
  or remove these capabilities from teachers.
- Users with `tool/capscheduler:view` see the names of all targets, including hidden
  course categories and courses, and the names of the administrators who started runs.
- The command line script can only be run on the server itself; Moodle refuses to run
  command line scripts from the web.

## Command line

```
php public/admin/tool/capscheduler/cli/run_job.php --list
php public/admin/tool/capscheduler/cli/run_job.php --id=5 --precheck --all
php public/admin/tool/capscheduler/cli/run_job.php --id=5 --run --non-interactive
```

`--help` shows all options. Exit codes: 0 = done, 1 = invalid options or job,
2 = precheck with errors or run not successful.

## Privacy

The plugin stores who changed a record last, who started a run and who gets the
notifications of a job. On a deletion request these data are anonymised, not deleted,
so that the jobs and their history stay traceable.

## Uninstalling

Uninstalling deletes the jobs, the history and the settings. **The permissions the jobs
have set stay as they are.** To take them back, undo the runs or run the reverse jobs
before uninstalling.

## For developers

### Structure

| Path | Content |
|---|---|
| `classes/local/` | Persistents (`job`, `target`, `pattern`, `rule`, `run`, `change`, `reverse`, `holiday`, `folder`) and the logic: `precheck`, `executor`, `undo`, `scheduler`, `prewarning`, `notifier`, `upcoming`, `access`, `page_helper`, `cli` |
| `classes/task/` | Scheduled tasks (running the jobs, nightly clean-up) and an ad hoc task for notifications |
| `classes/form/` | Forms of the pages |
| `classes/observer.php` | Reacts to deleted course categories and courses |
| `classes/event/` | Events for changes of jobs and for runs |
| `classes/external/` | Web services for the pages (precheck summary, search of targets) |
| `classes/reportbuilder/` | System report of the job list |
| `classes/privacy/` | Privacy API |
| `amd/src/` | JavaScript modules |
| `cli/run_job.php` | Command line script |

### Tests

```
php public/admin/tool/phpunit/cli/init.php
vendor/bin/phpunit --testsuite tool_capscheduler_testsuite

php public/admin/tool/behat/cli/init.php
vendor/bin/behat --config <behat_dataroot>/behatrun/behat/behat.yml --tags=@tool_capscheduler
```

The data generator (`tests/generator/lib.php`) creates folders, jobs, targets, patterns,
rules and holidays. In Behat:

```
Given the following "tool_capscheduler > jobs" exist:
  | name     | runtimes           |
  | My job   | ##tomorrow 10:00## |
And the following "tool_capscheduler > targets" exist:
  | job      | category    |
  | My job   | SMSB-WiSe26 |
And the following "tool_capscheduler > rules" exist:
  | job      | role    | capability             | permission |
  | My job   | student | enrol/self:unenrolself | prohibit   |
And the following "tool_capscheduler > job activations" exist:
  | job      |
  | My job   |
And I am on the "My job" "tool_capscheduler > Precheck" page
```

Pages: `Jobs`, `Archive`, `Upcoming runs`, `Holidays`, `Folders`; pages of a job:
`Edit`, `Targets`, `Rules`, `Precheck`, `Run`, `History`.

### JavaScript

```
npx grunt eslint:amd rollup:dist --root=public/admin/tool/capscheduler
```

### Continuous integration

`.github/workflows/ci.yml` runs [moodle-plugin-ci](https://moodlehq.github.io/moodle-plugin-ci/)
for Moodle 5.1, 5.2 and 5.3: code checks, PHPUnit and Behat.

## Further development

Planned features are listed in [ROADMAP.md](ROADMAP.md), changes per version in
[CHANGES.md](CHANGES.md).

## License

2026 Stephan Domanowski <stephan.domanowski@hochschule-stralsund.de>

This program is free software: you can redistribute it and/or modify it under the terms
of the GNU General Public License as published by the Free Software Foundation, either
version 3 of the License, or (at your option) any later version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY
WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A
PARTICULAR PURPOSE. See the GNU General Public License for more details.

You should have received a copy of the GNU General Public License along with this
program. If not, see <https://www.gnu.org/licenses/>.
