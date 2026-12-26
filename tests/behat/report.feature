@mod @mod_confcheckin
Feature: The check-in report is sorted by clicking its column headers
  In order to find a participant quickly at the registration desk
  As a teacher
  I need to sort the check-in report by any of its columns

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry     | Teacher  | teacher1@example.com |
      | ann      | Ann       | Cole     | ann@example.com      |
      | bob      | Bob       | Abe      | bob@example.com      |
      | cat      | Cat       | Baba     | cat@example.com      |
    And the following "courses" exist:
      | fullname        | shortname | summary |
      | MoodleMoot 2027 | MOOT27    |         |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | MOOT27 | editingteacher |
      | ann      | MOOT27 | student        |
      | bob      | MOOT27 | student        |
      | cat      | MOOT27 | student        |
    And the following "activities" exist:
      | activity    | name               | intro | course | idnumber |
      | confcheckin | Conference tickets |       | MOOT27 | cc1      |
    And the following "mod_confcheckin > ticket types" exist:
      | confcheckin | name     |
      | cc1         | Attendee |
      | cc1         | Speaker  |
    And the following "mod_confcheckin > tickets" exist:
      | tickettype | user | checkedin |
      | Attendee   | ann  | 1         |
      | Speaker    | bob  | 0         |

  Scenario: Clicking the ticket type header sorts the report ascending, then descending
    Given I am on the "cc1" "Activity" page logged in as "teacher1"
    And I follow "Tickets and check-in"
    And "Bob Abe" "text" should appear before "Cat Baba" "text"
    And "Cat Baba" "text" should appear before "Ann Cole" "text"
    When I click on "Ticket type name" "link" in the "table.mod_confcheckin-report-table thead" "css_element"
    Then "Ann Cole" "text" should appear before "Cat Baba" "text"
    And "Cat Baba" "text" should appear before "Bob Abe" "text"
    And I click on "Ticket type name" "link" in the "table.mod_confcheckin-report-table thead" "css_element"
    And "Bob Abe" "text" should appear before "Cat Baba" "text"
    And "Cat Baba" "text" should appear before "Ann Cole" "text"
    And I click on "Check in" "link" in the "Bob Abe" "table_row"
    And I should see "Remove check-in" in the "Bob Abe" "table_row"
    And "Bob Abe" "text" should appear before "Cat Baba" "text"
    And "Cat Baba" "text" should appear before "Ann Cole" "text"

  Scenario: The report counts tickets, filters people and offers Check in for conference tickets only
    Given the following "mod_confcheckin > ticket types" exist:
      | confcheckin | name    | isconference |
      | cc1         | Dinner  | 0            |
      | cc1         | Regular | 1            |
    And the following "mod_confcheckin > tickets" exist:
      | tickettype | user | origin   |
      | Dinner     | cat  | purchase |
      | Regular    | bob  | free     |
    When I am on the "cc1" "Activity" page logged in as "teacher1"
    And I follow "Tickets and check-in"
    Then "Check in" "link" should exist in the "Bob Abe" "table_row"
    And "Check in" "link" should not exist in the "Cat Baba" "table_row"
    And I should see "Purchased" in the "Cat Baba" "table_row"
    And I set the field "Ticket type name" to "No ticket"
    And I press "Go"
    And I should see "Terry Teacher" in the "table.mod_confcheckin-report-table" "css_element"
    And I should not see "Cat Baba"
    And I click on "1" "link" in the "Dinner" "table_row"
    And I should see "Cat Baba"
    And I should not see "Terry Teacher" in the "table.mod_confcheckin-report-table" "css_element"
