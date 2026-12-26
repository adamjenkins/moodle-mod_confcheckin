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
    And I should see "Tickets and check-in"
    And I should see "Print all badges (one PDF, by last name)"
    And I should see "Print all badges (one PDF, by first name)"

  Scenario: A student can get a ticket but sees none of the organiser's actions
    When I am on the "cc1" "Activity" page logged in as "student1"
    Then I should see "Buy or claim a ticket"
    And I should not see "Manage ticket types"
    And I should not see "Scan check-in"
    And I should not see "Tickets and check-in"
    And I should not see "Print all badges (one PDF, by last name)"

  Scenario: A ticket holder sees their QR code first, and someone without a ticket sees none
    Given the following "users" exist:
      | username | firstname | lastname | email           |
      | ann      | Ann       | Cole     | ann@example.com |
    And the following "course enrolments" exist:
      | user | course | role    |
      | ann  | MOOT27 | student |
    And the following "mod_confcheckin > ticket types" exist:
      | confcheckin | name     |
      | cc1         | Attendee |
    And the following "mod_confcheckin > tickets" exist:
      | tickettype | user |
      | Attendee   | ann  |
    When I am on the "cc1" "Activity" page logged in as "ann"
    Then "//img[@alt='Your QR code']" "xpath_element" should appear before "Buy or claim a ticket" "link"
    And I should see "Show this QR code to the staff at check-in."
    And I am on the "cc1" "Activity" page logged in as "student1"
    And I should see "Buy or claim a ticket"
    And "//img[@alt='Your QR code']" "xpath_element" should not exist

  Scenario: A teacher sets a template's page size and margin
    Given I am on the "cc1" "Activity" page logged in as "teacher1"
    And I follow "Manage badge/ticket/receipt/certificate templates"
    Then the field "Page size" matches value "Japanese postcard (hagaki), 100 × 148 mm (portrait)"
    And the field "Page margin (mm)" matches value "6"
    And I should see "[[affiliation]]"
    When I set the following fields to these values:
      | Page size        | Business card, 91 × 55 mm (landscape) |
      | Page margin (mm) | 19                                    |
    And I press "Save changes"
    Then I should see "Enter a margin from 0 to 18 mm for this page size."
    When I set the field "Page margin (mm)" to "4"
    And I press "Save changes"
    Then I should see "Template saved."
    And the field "Page size" matches value "Business card, 91 × 55 mm (landscape)"
    And the field "Page margin (mm)" matches value "4"
    And I follow "Certificate"
    And the field "Page size" matches value "A4, 210 × 297 mm (portrait)"
    And the field "Page margin (mm)" matches value "15"
