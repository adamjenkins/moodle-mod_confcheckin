@mod @mod_confcheckin
Feature: The Conference check-in page offers each role its own actions
  In order to run a conference's ticketing
  As a teacher or a student
  I need to see the actions my role allows and no others

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry     | Teacher  | teacher1@example.com |
      | student1 | Sam       | Student  | student1@example.com |
    And the following "courses" exist:
      | fullname        | shortname | summary |
      | MoodleMoot 2027 | MOOT27    |         |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | MOOT27 | editingteacher |
      | student1 | MOOT27 | student        |
    And the following "activities" exist:
      | activity    | name               | intro | course | idnumber |
      | confcheckin | Conference tickets |       | MOOT27 | cc1      |

  Scenario: A teacher sees the organiser's actions
    When I am on the "cc1" "Activity" page logged in as "teacher1"
    Then I should see "Manage ticket types"
    And I should see "Manage promo codes"
    And I should see "Scan check-in"
    And I should see "Check-in report"

  Scenario: A student can get a ticket but sees none of the organiser's actions
    When I am on the "cc1" "Activity" page logged in as "student1"
    Then I should see "Buy or claim a ticket"
    And I should not see "Manage ticket types"
    And I should not see "Scan check-in"
    And I should not see "Check-in report"
