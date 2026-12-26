@mod @mod_confcheckin
Feature: The amounts on receipts
  In order to hand out receipts that are right
  As a manager
  I need to see and correct the amount on a receipt

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry     | Teacher  | teacher1@example.com |
      | manager1 | Mana      | Ger      | manager1@example.com |
      | ann      | Ann       | Cole     | ann@example.com      |
      | bob      | Bob       | Abe      | bob@example.com      |
    And the following "courses" exist:
      | fullname        | shortname | summary |
      | MoodleMoot 2027 | MOOT27    |         |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | MOOT27 | editingteacher |
      | manager1 | MOOT27 | manager        |
      | ann      | MOOT27 | student        |
      | bob      | MOOT27 | student        |
    And the following "activities" exist:
      | activity    | name               | intro | course | idnumber |
      | confcheckin | Conference tickets |       | MOOT27 | cc1      |
    And the following "mod_confcheckin > ticket types" exist:
      | confcheckin | name     | price   |
      | cc1         | Attendee | 5000.00 |
    And the following "mod_confcheckin > tickets" exist:
      | tickettype | user | origin   |
      | Attendee   | ann  | purchase |
      | Attendee   | bob  | grant    |

  Scenario: A manager corrects the amount on a receipt
    Given I am on the "cc1" "Activity" page logged in as "manager1"
    When I follow "Receipt amounts"
    Then I should see "The ticket type's price now" in the "Ann Cole" "table_row"
    And I should see "5,000" in the "Bob Abe" "table_row"
    And I click on "Correct the amount on the receipt of Ann Cole" "link" in the "Ann Cole" "table_row"
    And I set the field "Amount on the receipt" to "12.5"
    And I press "Save changes"
    And I should not see "The amount on the receipt was changed."
    And I set the field "Amount on the receipt" to "4500"
    And I press "Save changes"
    And I should see "The amount on the receipt was changed."
    And I should see "4,500" in the "Ann Cole" "table_row"
    And I should see "Corrected by hand" in the "Ann Cole" "table_row"

  Scenario: A teacher is warned before a price change, and cannot correct receipts
    Given I am on the "cc1" "Activity" page logged in as "teacher1"
    And I should not see "Receipt amounts"
    When I follow "Manage ticket types"
    And I click on "Edit" "link" in the "Attendee" "table_row"
    Then I should see "Tickets of this type with no amount of their own: 2."
