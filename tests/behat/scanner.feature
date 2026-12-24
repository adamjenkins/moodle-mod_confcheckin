@mod @mod_confcheckin
Feature: The scanner page
  In order to scan badges at the right door
  As a teacher
  I need to choose the checkpoint and keep my sound setting

  # Behat has no camera, so nothing is scanned here: the scan itself is covered by PHPUnit.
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

  Scenario: With two checkpoints the scanner asks where it is scanning
    Given the following "mod_confcheckin > checkpoints" exist:
      | confcheckin | name      |
      | cc1         | Reception |
    And I am on the "cc1" "Activity" page logged in as "teacher1"
    When I follow "Scan check-in"
    Then I should see "Where is this device scanning?"
    And I follow "Reception"
    And I should see "Reception" in the ".mod_confcheckin-scanner-checkpointname" "css_element"
    And I follow "Change checkpoint"
    And I should see "Where is this device scanning?"

  Scenario: With one checkpoint the scanner opens at it
    Given I am on the "cc1" "Activity" page logged in as "teacher1"
    When I follow "Scan check-in"
    Then I should see "Check-in" in the ".mod_confcheckin-scanner-checkpointname" "css_element"
    And I should not see "Where is this device scanning?"

  @javascript
  Scenario: The mute choice is kept after a reload and a new login
    Given I am on the "cc1" "Activity" page logged in as "teacher1"
    And I follow "Scan check-in"
    And the field "Mute sound" matches value "0"
    When I set the field "Mute sound" to "1"
    And I reload the page
    Then the field "Mute sound" matches value "1"
    And I log out
    And I am on the "cc1" "Activity" page logged in as "teacher1"
    And I follow "Scan check-in"
    And the field "Mute sound" matches value "1"
