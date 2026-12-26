@mod @mod_confcheckin
Feature: Conference check-in obeys separate groups
  In order to keep each group's people to its own staff
  As a teacher who cannot access all groups
  I need to see only the people of my own groups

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
    And the following "groups" exist:
      | name  | course | idnumber |
      | East  | MOOT27 | G1       |
      | West  | MOOT27 | G2       |
    And the following "group members" exist:
      | user     | group |
      | teacher1 | G1    |
      | ann      | G1    |
      | bob      | G2    |
    And the following "permission overrides" exist:
      | capability                  | permission | role           | contextlevel | reference |
      | moodle/site:accessallgroups | Prevent    | editingteacher | Course       | MOOT27    |

  Scenario: The Checkpoints page counts only the people of the teacher's groups
    Given the following "activities" exist:
      | activity    | name               | intro | course | idnumber | groupmode |
      | confcheckin | Conference tickets |       | MOOT27 | cc1      | 1         |
    And the following "mod_confcheckin > ticket types" exist:
      | confcheckin | name     |
      | cc1         | Attendee |
    And the following "mod_confcheckin > tickets" exist:
      | tickettype | user |
      | Attendee   | ann  |
      | Attendee   | bob  |
    And the following "mod_confcheckin > scans" exist:
      | checkpoint | user |
      | Check-in   | ann  |
      | Check-in   | bob  |
    And I am on the "cc1" "Activity" page logged in as "teacher1"
    When I follow "Checkpoints"
    Then "1" "link" should exist in the "Check-in" "table_row"
    And "2" "link" should not exist in the "Check-in" "table_row"
    And I click on "1" "link" in the "Check-in" "table_row"
    And I should see "Ann Cole"
    And I should not see "Bob Abe"

  Scenario: A course that forces separate groups limits the check-in report
    Given the following "courses" exist:
      | fullname     | shortname | summary | groupmode | groupmodeforce |
      | Forced event | FORCED    |         | 1         | 1              |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | FORCED | editingteacher |
      | ann      | FORCED | student        |
      | bob      | FORCED | student        |
    And the following "groups" exist:
      | name  | course | idnumber |
      | North | FORCED | G3       |
      | South | FORCED | G4       |
    And the following "group members" exist:
      | user     | group |
      | teacher1 | G3    |
      | ann      | G3    |
      | bob      | G4    |
    And the following "permission overrides" exist:
      | capability                  | permission | role           | contextlevel | reference |
      | moodle/site:accessallgroups | Prevent    | editingteacher | Course       | FORCED    |
    And the following "activities" exist:
      | activity    | name           | intro | course | idnumber |
      | confcheckin | Forced tickets |       | FORCED | cc2      |
    And I am on the "cc2" "Activity" page logged in as "teacher1"
    When I follow "Tickets and check-in"
    Then I should see "Ann Cole"
    And I should not see "Bob Abe"
