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
    Then I should see "Only the people who run this event see this section."
    And I should see "Manage ticket types"
    And I should see "Manage promo codes"
    And I should see "Scan check-in"
    And I should see "Tickets and check-in"
    And I should see "Print all badges (one PDF, by last name)"
    And I should see "Print all badges (one PDF, by first name)"

  Scenario: A student can get a ticket but sees none of the organiser's actions
    When I am on the "cc1" "Activity" page logged in as "student1"
    Then I should see "Buy or claim a ticket"
    And I should not see "Management"
    And I should not see "Manage ticket types"
    And I should not see "Scan check-in"
    And I should not see "Tickets and check-in"
    And I should not see "Print all badges (one PDF, by last name)"

  Scenario: A ticket is claimed on the activity page or on the ticket page, and each returns to itself
    Given the following "mod_confcheckin > ticket types" exist:
      | confcheckin | name     |
      | cc1         | Attendee |
    When I am on the "cc1" "Activity" page logged in as "student1"
    And I press "Get free ticket"
    Then "//img[@alt='Your QR code']" "xpath_element" should exist
    And "Your tickets" "heading" should appear before "Buy or claim a ticket" "heading"
    And I am on the "cc1" "Activity" page logged in as "teacher1"
    And "Buy or claim a ticket" "heading" should appear before "Management" "heading"
    And I follow "Ticket page on its own"
    And I press "Get free ticket"
    And "Your tickets" "heading" should exist
    And I should not see "Management"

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
    Then "//img[@alt='Your QR code']" "xpath_element" should appear before "Buy or claim a ticket" "heading"
    And I should see "Show this QR code to the staff at check-in."
    And I am on the "cc1" "Activity" page logged in as "student1"
    And I should see "Buy or claim a ticket"
    And "//img[@alt='Your QR code']" "xpath_element" should not exist

  @javascript
  Scenario: A ticket of a hidden type is under the QR code, and its download follows the activity's switch
    Given the following "mod_confcheckin > ticket types" exist:
      | confcheckin | name  | visible |
      | cc1         | Staff | 0       |
    And the following "mod_confcheckin > tickets" exist:
      | tickettype | user     |
      | Staff      | student1 |
    When I am on the "cc1" "Activity" page logged in as "student1"
    Then "Your tickets" "heading" should appear after "//img[@alt='Your QR code']" "xpath_element"
    And "Your tickets" "heading" should appear before "Buy or claim a ticket" "heading"
    And I should see "Staff" in the "region-main" "region"
    And "Badge" "link" should exist in the "region-main" "region"
    And I am on the "cc1" "confcheckin activity editing" page logged in as "teacher1"
    And I expand all fieldsets
    And I set the following fields to these values:
      | Ticket sales open | 0 |
      | Badges open       | 0 |
    And I press "Save and display"
    And I am on the "cc1" "Activity" page logged in as "student1"
    And I should see "Not open for download at the moment: Badge."
    And "Badge" "link" should not exist in the "region-main" "region"
    And "Ticket" "link" should exist in the "region-main" "region"
    And I should see "Ticket sales are closed at the moment."
    And "Redeem" "button" should not exist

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
