@mod @mod_confcheckin
Feature: Checkpoints and their report
  In order to know who came in at each door
  As a teacher
  I need to set up checkpoints and read a report for each

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry     | Teacher  | teacher1@example.com |
      | ann      | Ann       | Cole     | ann@example.com      |
      | bob      | Bob       | Abe      | bob@example.com      |
      | cat      | Cat       | Baba     | cat@example.com      |
      | dan      | Dan       | Eve      | dan@example.com      |
    And the following "courses" exist:
      | fullname        | shortname | summary |
      | MoodleMoot 2027 | MOOT27    |         |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | MOOT27 | editingteacher |
      | ann      | MOOT27 | student        |
      | bob      | MOOT27 | student        |
      | cat      | MOOT27 | student        |
      | dan      | MOOT27 | student        |
    And the following "activities" exist:
      | activity    | name               | intro | course | idnumber |
      | confcheckin | Conference tickets |       | MOOT27 | cc1      |
    And the following "mod_confcheckin > ticket types" exist:
      | confcheckin | name     |
      | cc1         | Attendee |
      | cc1         | Speaker  |
    And the following "mod_confcheckin > tickets" exist:
      | tickettype | user |
      | Speaker    | ann  |
      | Attendee   | bob  |
      | Attendee   | cat  |

  Scenario: A teacher adds a checkpoint
    Given I am on the "cc1" "Activity" page logged in as "teacher1"
    And I follow "Checkpoints"
    And "Check-in" "table_row" should exist
    When I set the following fields to these values:
      | id_name | Reception  |
      | id_mode | Once a day |
    And I press "Add checkpoint"
    Then I should see "Checkpoint saved."
    And I should see "Once a day" in the "Reception" "table_row"
    And I should see "Any ticket of this activity" in the "Reception" "table_row"

  Scenario: The checkpoint report's three tabs, sorted by a header
    Given the following "mod_confcheckin > scans" exist:
      | checkpoint | user |
      | Check-in   | ann  |
      | Check-in   | bob  |
      | Check-in   | dan  |
    And I am on the "cc1" "Activity" page logged in as "teacher1"
    When I follow "Checkpoint report"
    Then "Ann Cole" "text" should appear before "Bob Abe" "text"
    And I should not see "Cat Baba"
    And I should not see "Dan Eve"
    And I click on "Came in with" "link" in the "table.generaltable thead" "css_element"
    And "Bob Abe" "text" should appear before "Ann Cole" "text"
    And I follow "Not yet (1)"
    And I should see "Attendee" in the "Cat Baba" "table_row"
    And I should not see "Ann Cole"
    And I follow "Turned away (1)"
    And I should see "No ticket that admits here" in the "Dan Eve" "table_row"
    And I should not see "Cat Baba"
