@mod @mod_confcheckin @editor_tiny
Feature: Badge, ticket, receipt and certificate templates
  In order to print badges that look like our conference
  As a teacher
  I need to save templates with pictures and move them between activities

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
      | confcheckin | name      |
      | cc1         | Attendee  |
      | cc1         | Reception |

  @javascript
  Scenario: A template with a picture in it can be saved
    Given the following "mod_confcheckin > picture templates" exist:
      | confcheckin | templatetype |
      | cc1         | badge        |
    And I am on the "cc1" "mod_confcheckin > Templates page" page logged in as "teacher1"
    When I set the field "Page size" to "A4, 210 × 297 mm (portrait)"
    And I press "Save changes"
    Then I should see "Template saved."
    And the "badge" template of "cc1" should hold its picture

  @javascript @_file_upload
  Scenario: Templates are imported from a file, their ticket type matched by name
    Given the following "mod_confcheckin > picture templates" exist:
      | confcheckin | templatetype |
      | cc1         | badge        |
    And I am on the "cc1" "mod_confcheckin > Templates page" page logged in as "teacher1"
    And "Export all templates" "button" should exist
    When I press "Import templates"
    And I upload "mod/confcheckin/tests/fixtures/templates.json" file to "Template file" filemanager
    And I press "Continue"
    Then I should see "Import it, replacing the saved template"
    And the field "Reception" matches value "Reception"
    And I press "Import templates"
    And I should see "Templates imported: Badge, Ticket, Receipt, Certificate"
    And the "badge" template of "cc1" should hold its picture

  @javascript
  Scenario: The organiser is told whose badge does not fit, and can print the others
    Given the following "users" exist:
      | username | firstname | lastname | email           | institution |
      | ann      | Ann       | Cole     | ann@example.com | Xylo        |
      | bob      | Bob       | Abe      | bob@example.com | Institute Institute Institute Institute Institute Institute Institute Institute Institute Institute Institute Institute Institute Institute Institute Institute Institute Institute Institute Institute |
    And the following "course enrolments" exist:
      | user | course | role    |
      | ann  | MOOT27 | student |
      | bob  | MOOT27 | student |
    And the following "mod_confcheckin > picture templates" exist:
      | confcheckin | templatetype | content                                                              |
      | cc1         | badge        | <p>[[fullname]]</p><p style="font-size:50pt;">[[institution]]</p> |
    And the following "mod_confcheckin > tickets" exist:
      | tickettype | user |
      | Attendee   | ann  |
      | Attendee   | bob  |
    And I am on the "cc1" "confcheckin activity" page logged in as "teacher1"
    When I follow "Print badge details only (to overprint on the stock, by last name)"
    Then I should see "Badges that do not fit the template: 1."
    And I should see "Bob Abe"
    And I should not see "Ann Cole"
    And "Download the other badges" "button" should exist
