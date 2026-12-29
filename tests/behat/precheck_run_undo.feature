@tool @tool_capscheduler
Feature: Check, activate, run and undo a job
  In order to trust the changes of a job
  As a site administrator
  I need to check a job before it runs, run it by hand and undo the run

  Background:
    Given the following "categories" exist:
      | name        | idnumber    |
      | Winter 2026 | SMSB-WiSe26 |
    And the following "tool_capscheduler > jobs" exist:
      | name                   | runtimes           |
      | Close self-unenrolment | ##tomorrow 10:00## |
      | Empty job              | ##tomorrow 10:00## |
    And the following "tool_capscheduler > targets" exist:
      | job                    | category    |
      | Close self-unenrolment | SMSB-WiSe26 |
    And the following "tool_capscheduler > rules" exist:
      | job                    | role    | capability             | permission |
      | Close self-unenrolment | student | enrol/self:unenrolself | prohibit   |
    And I log in as "admin"

  Scenario: The precheck names what is missing
    When I am on the "Empty job" "tool_capscheduler > Precheck" page
    Then I should see "The job has no targets."
    And I should see "The job has no rules."

  Scenario: Activate a job on its precheck
    Given I am on the "Close self-unenrolment" "tool_capscheduler > Precheck" page
    And I should not see "The job has no targets."
    When I press "Activate"
    Then I should see "The job \"Close self-unenrolment\" has been activated."

  Scenario: Run a job by hand and undo the run
    Given I am on the "Close self-unenrolment" "tool_capscheduler > Run" page
    When I press "Run now"
    Then I should see "has been run: 1 permission(s) changed"
    And I am on the "Close self-unenrolment" "tool_capscheduler > History" page
    And I should see "Successful"
    And I should see "Manual (Admin User)"
    When I click on "Undo this run" "link"
    And I press "Undo"
    Then I should see "has been undone: 1 permission(s) reset"
