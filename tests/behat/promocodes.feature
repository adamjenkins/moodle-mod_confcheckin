@mod @mod_confcheckin
Feature: Organisers manage promo codes
  In order to give sponsors their codes without typing everything again
  As a teacher
  I need to correct, copy and change promo codes

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry     | Teacher  | teacher1@example.com |
    And the following "courses" exist:
      | fullname        | shortname | summary |
      | MoodleMoot 2027 | MOOT27    |         |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | MOOT27 | editingteacher |
    And the following "activities" exist:
      | activity    | name               | intro | course | idnumber |
      | confcheckin | Conference tickets |       | MOOT27 | cc1      |
    And the following "mod_confcheckin > ticket types" exist:
      | confcheckin | name    |
      | cc1         | Member  |
      | cc1         | Student |
    And I am on the "cc1" "mod_confcheckin > Promo codes page" page logged in as "teacher1"
    And I set the following fields to these values:
      | Promo code         | ACME    |
      | Grants ticket type | Student |
      | Sponsor or company | Acme    |
    And I press "Add promo code"

  Scenario: A code's ticket type is corrected
    When I click on "Edit" "link" in the "ACME" "table_row"
    And I set the field "Grants ticket type" to "Member"
    And I press "Save changes"
    Then I should see "Promo code updated."
    And I should see "Member" in the "ACME" "table_row"

  Scenario: A new code starts with the last one's settings, and a copy needs a code of its own
    Then the following fields match these values:
      | Promo code         |         |
      | Grants ticket type | Student |
      | Sponsor or company | Acme    |
    When I click on "Copy" "link" in the "ACME" "table_row"
    And I press "Add promo code"
    Then I should see "That code is already in use for this activity."
    When I set the field "Promo code" to "ACME-2"
    And I press "Add promo code"
    Then I should see "Promo code added."
    And I should see "Student" in the "ACME-2" "table_row"

  @javascript
  Scenario: Several codes are changed at once
    Given I set the field "Promo code" to "BETA"
    And I press "Add promo code"
    When I click on "Select all" "checkbox"
    And I press "Change selected codes"
    Then I should see "Change 2 promo codes"
    And I should see "ACME, BETA"
    When I press "Save changes"
    Then I should see "Choose a ticket type, or tick this to change the expiry date."
    When I set the field "Grants ticket type" to "Member"
    And I click on "Change the expiry date" "checkbox"
    And I set the field "timeexpires[enabled]" to "1"
    And I set the field "timeexpires[year]" to "2030"
    And I press "Save changes"
    Then I should see "Promo codes updated: 2."
    And I should see "Member" in the "ACME" "table_row"
    And I should see "2030" in the "ACME" "table_row"
    And I should see "2030" in the "BETA" "table_row"
