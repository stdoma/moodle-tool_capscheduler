@tool @tool_capscheduler
Feature: See the upcoming runs of the jobs
  In order to know when permissions will change
  As a site administrator
  I need a list of the upcoming runs that I can filter

  Background:
    Given the following "categories" exist:
      | name        | idnumber    |
      | Winter 2026 | SMSB-WiSe26 |
    And the following "tool_capscheduler > jobs" exist:
      | name       | runtimes           |
      | Open job   | ##tomorrow 10:00## |
      | Later job  | ##+10 days 10:00## |
      | Paused job | ##tomorrow 11:00## |
    And the following "tool_capscheduler > targets" exist:
      | job        | category    |
      | Open job   | SMSB-WiSe26 |
      | Later job  | SMSB-WiSe26 |
      | Paused job | SMSB-WiSe26 |
    And the following "tool_capscheduler > rules" exist:
      | job        | role    | capability             | permission |
      | Open job   | student | enrol/self:unenrolself | prohibit   |
      | Later job  | student | enrol/self:unenrolself | prohibit   |
      | Paused job | student | enrol/self:unenrolself | prohibit   |
    And the following "tool_capscheduler > job activations" exist:
      | job       |
      | Open job  |
      | Later job |
    And I log in as "admin"

  @javascript
  Scenario: Filter the upcoming runs without loading the page again
    When I am on the "tool_capscheduler > Upcoming runs" page
    Then I should see "Open job"
    And I should see "Later job"
    And I should not see "Paused job"
    And I should see "OK" in the "Open job" "table_row"
    When I click on "7 days" "link" in the "[data-region=filters]" "css_element"
    Then I should see "Open job"
    And I should not see "Later job"
    When I click on "Inactive" "link" in the "[data-region=filters]" "css_element"
    Then I should see "Paused job"
    And I should not see "Open job"
