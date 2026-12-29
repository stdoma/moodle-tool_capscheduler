@tool @tool_capscheduler
Feature: View the jobs without changing them
  In order to know which permissions will change
  As a user with the capability to view the jobs
  I need to see the jobs and their prechecks, but not change them

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | viewer   | Vera      | Viewer   |
    And the following "roles" exist:
      | shortname | name              |
      | capviewer | Capability viewer |
    And the following "role capability" exists:
      | role                   | capviewer |
      | tool/capscheduler:view | allow     |
    And the following "role assigns" exist:
      | user   | role      | contextlevel | reference |
      | viewer | capviewer | System       |           |
    And the following "categories" exist:
      | name        | idnumber    |
      | Winter 2026 | SMSB-WiSe26 |
    And the following "tool_capscheduler > jobs" exist:
      | name           | runtimes           |
      | Semester start | ##tomorrow 10:00## |
    And the following "tool_capscheduler > targets" exist:
      | job            | category    |
      | Semester start | SMSB-WiSe26 |
    And the following "tool_capscheduler > rules" exist:
      | job            | role    | capability             | permission |
      | Semester start | student | enrol/self:unenrolself | prohibit   |

  Scenario: A viewer sees the jobs but cannot change them
    Given I log in as "viewer"
    When I am on the "tool_capscheduler > Jobs" page
    Then I should see "Semester start"
    And I should see "Only site administrators can change, activate or run them."
    And "Add job" "button" should not exist
    And I am on the "Semester start" "tool_capscheduler > Precheck" page
    And "Activate" "button" should not exist
