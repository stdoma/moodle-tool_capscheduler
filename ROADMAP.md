# Roadmap

Planned features of the capability scheduler. Each entry will also be filed as an
issue in the repository, where it can be discussed.

## Search in the recipient list

The recipients of a job are chosen from all users with the capability to view the jobs.
On sites with many such users, the list gets long. From a certain number of users on,
the form should offer a search instead of a plain list.

## Report builder data source

A data source for custom reports with the jobs, their runs and the changes of the runs,
e.g. for reports across all jobs or for scheduled report emails.

## Tests on large sites

Test and tune the precheck, the runs and the upcoming runs on sites with many course
categories, courses and jobs, e.g. thousands of courses matched by a pattern.

## Placeholder for the semester in patterns

Patterns contain the semester as fixed text, e.g. `SMSB-WiSe26*`, and are changed by
hand once per semester. A placeholder for the current or next semester, e.g.
`SMSB-{semester}*`, would make this unnecessary. It needs a setting that defines the
semesters and how they are written in the ID numbers.
