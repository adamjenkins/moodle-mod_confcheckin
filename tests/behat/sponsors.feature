@mod @mod_confcheckin
Feature: Sponsors and their guest tickets
  In order to let sponsors invite guests without seeing our attendees
  As a teacher
  I need to set up sponsors and take back a guest ticket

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
      | confcheckin | name  |
      | cc1         | Guest |

  Scenario: A teacher adds a sponsor
    Given I am on the "cc1" "Activity" page logged in as "teacher1"
    And I follow "Sponsors"
    When I set the following fields to these values:
      | id_name         | Acme  |
      | id_tickettypeid | Guest |
      | id_allowance    | 5     |
    And I press "Add sponsor"
    Then I should see "Sponsor saved."
    And I should see "Guest" in the "Acme" "table_row"
    And I should see "5" in the "Acme" "table_row"

  Scenario: A teacher takes back a guest ticket
    Given the following "mod_confcheckin > sponsors" exist:
      | confcheckin | name | tickettype |
      | cc1         | Acme | Guest      |
    And the following "mod_confcheckin > guest tickets" exist:
      | sponsor | user |
      | Acme    | ann  |
    And I am on the "cc1" "Activity" page logged in as "teacher1"
    And I follow "Sponsors"
    When I click on "Undo" "link" in the "Ann Cole" "table_row"
    Then I should see "Take back the guest ticket of Ann Cole?"
    And I should not see "has already been let in"
    And I press "Continue"
    And I should see "Guest ticket taken back"
    And I should see "No guest tickets given yet."

  Scenario: A teacher is warned before taking back the ticket of a guest who is in
    Given the following "mod_confcheckin > sponsors" exist:
      | confcheckin | name | tickettype |
      | cc1         | Acme | Guest      |
    And the following "mod_confcheckin > guest tickets" exist:
      | sponsor | user |
      | Acme    | ann  |
    And the following "mod_confcheckin > scans" exist:
      | checkpoint | user |
      | Check-in   | ann  |
    And I am on the "cc1" "Activity" page logged in as "teacher1"
    And I follow "Sponsors"
    When I click on "Undo" "link" in the "Ann Cole" "table_row"
    Then I should see "Ann Cole has already been let in with this guest ticket."
    And I press "Continue"
    And I should see "Guest ticket taken back"

  Scenario: Only a sponsor's staff can give its guest tickets, and they see no list
    Given the following "mod_confcheckin > sponsors" exist:
      | confcheckin | name | tickettype | staff |
      | cc1         | Acme | Guest      | bob   |
    And the following "mod_confcheckin > guest tickets" exist:
      | sponsor | user |
      | Acme    | ann  |
    When I am on the "cc1" "mod_confcheckin > Sponsor page" page logged in as "cat"
    Then I should see "You are not on the staff of any sponsor of this event."
    And I should not see "Acme"
    And I am on the "cc1" "Activity" page logged in as "bob"
    And I follow "Give guest tickets"
    And I should see "Acme" in the ".mod_confcheckin-scanner-checkpointname" "css_element"
    And I should not see "Ann Cole"
