@tool @tool_capscheduler
Feature: Manage the jobs of the capability scheduler
  In order to change permissions at set times
  As a site administrator
  I need to add jobs and their targets

  Background:
    Given the following "categories" exist:
      | name        | idnumber    |
      | Winter 2026 | SMSB-WiSe26 |
    And I log in as "admin"

  Scenario: Add a job
    Given I am on the "tool_capscheduler > Jobs" page
    When I press "Add job"
    And I set the following fields to these values:
      | Name | Close self-unenrolment |
    And I press "Save changes"
    And I am on the "tool_capscheduler > Jobs" page
    Then I should see "Inactive" in the "Close self-unenrolment" "table_row"

  Scenario: Add a pattern as target of a job
    Given the following "tool_capscheduler > jobs" exist:
      | name            |
      | Semester change |
    And I am on the "Semester change" "tool_capscheduler > Targets" page
    When I click on "Add pattern" "link"
    And I set the field "Pattern" to "SMSB-*"
    And I press "Add pattern"
    Then I should see "SMSB-*"

  Scenario: Go back from the upcoming runs to the job list
    Given I am on the "tool_capscheduler > Upcoming runs" page
    When I click on "Back" "link"
    Then "Add job" "button" should exist
