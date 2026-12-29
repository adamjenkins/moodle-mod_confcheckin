@mod @mod_confcheckin
Feature: Choose which documents a ticket type gives
  In order to sell a dinner ticket that gives no badge and no certificate
  As a teacher
  I need to switch documents off for a ticket type

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry     | Teacher  | teacher1@example.com |
      | ann      | Ann       | Cole     | ann@example.com      |
    And the following "courses" exist:
      | fullname        | shortname | summary |
      | MoodleMoot 2027 | MOOT27    |         |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | MOOT27 | editingteacher |
      | ann      | MOOT27 | student        |
    And the following "activities" exist:
      | activity    | name               | intro                   | course | idnumber |
      | confcheckin | Conference tickets | Get your tickets here.  | MOOT27 | cc1      |
    And the following "mod_confcheckin > ticket types" exist:
      | confcheckin | name   |
      | cc1         | Dinner |
    And the following "mod_confcheckin > tickets" exist:
      | tickettype | user |
      | Dinner     | ann  |

  @javascript
  Scenario: Switching a badge off in the list takes it from the holder's page
    Given I am on the "cc1" "Activity" page logged in as "teacher1"
    And I follow "Manage ticket types"
    And the field "Badge (Dinner)" matches value "1"
    When I click on "Badge (Dinner)" "checkbox"
    Then the field "Badge (Dinner)" matches value ""
    And I reload the page
    And the field "Badge (Dinner)" matches value ""
    And the field "Receipt (Dinner)" matches value "1"
    And I am on the "cc1" "Activity" page logged in as "ann"
    And "Ticket" "link" should exist in the "Dinner" "table_row"
    And "Badge" "link" should not exist in the "Dinner" "table_row"

  Scenario Outline: The activity's description stays off the management pages
    Given I am on the "cc1" "Activity" page logged in as "teacher1"
    And I should see "Get your tickets here."
    When I follow "<page>"
    Then I should not see "Get your tickets here."

    Examples:
      | page                                              |
      | Manage ticket types                               |
      | Manage promo codes                                |
      | Promo code report                                 |
      | Tickets and check-in                              |
      | Checkpoint report                                 |
      | Manage badge/ticket/receipt/certificate templates |

  Scenario: A person with a conference ticket is offered the banquet but no second conference ticket
    Given the following "mod_confcheckin > ticket types" exist:
      | confcheckin | name    | isconference |
      | cc1         | Member  | 1            |
      | cc1         | Student | 1            |
    And the following "mod_confcheckin > tickets" exist:
      | tickettype | user |
      | Member     | ann  |
    When I am on the "cc1" "Activity" page logged in as "ann"
    Then I should see "You already have your ticket for the conference. Your “Member” ticket gets you in."
    And I should see "These tickets are for the same thing, so you do not need them: Student."
    And "Get free ticket" "button" should exist in the "//div[contains(@class, 'card-body')][contains(., 'Dinner')]" "xpath_element"
    And I am on the "cc1" "Activity" page logged in as "teacher1"
    And I follow "Tickets and check-in"
    And I click on "Revoke: Member" "link" in the "Ann Cole" "table_row"
    And I press "Continue"
    And I should see "Ticket revoked."
    And I am on the "cc1" "Activity" page logged in as "ann"
    And I should not see "You already have your ticket for the conference"

  @javascript
  Scenario: Someone who has their ticket is told so before anything else about it
    Given the following "mod_confcheckin > ticket types" exist:
      | confcheckin | name     | capacity | soldcount | maxperuser |
      | cc1         | Workshop | 1        | 0         | 1          |
    And the following "mod_confcheckin > tickets" exist:
      | tickettype | user |
      | Workshop   | ann  |
    When I am on the "cc1" "Activity" page logged in as "ann"
    Then I should see "You already have a ticket for this." in the "//div[contains(@class, 'card-body')][contains(., 'Workshop')]" "xpath_element"
    And I should not see "Sold out"
    And ".mod_confcheckin-flash" "css_element" should not exist
    And I follow "Show my ticket"
    And I should see "Workshop" in the "tr.mod_confcheckin-flash" "css_element"
    And I should not see "Dinner" in the "tr.mod_confcheckin-flash" "css_element"

  @javascript
  Scenario: One banquet ticket each, paid or free
    Given the following "mod_confcheckin > ticket types" exist:
      | confcheckin | name           | isconference |
      | cc1         | Member         | 1            |
      | cc1         | Banquet (free) | 0            |
    And I am on the "cc1" "Activity" page logged in as "teacher1"
    And I follow "Manage ticket types"
    And I follow "Manage ticket categories"
    And I set the following fields to these values:
      | Category name           | Banquet |
      | Most tickets per person | 1       |
    And I press "Add category"
    And I should see "Category saved."
    And I should see "Member" in the "Conference" "table_row"
    When I follow "Manage ticket types"
    And I set the field "Category (Dinner)" to "Banquet"
    And I set the field "Category (Banquet (free))" to "Banquet"
    Then I should see "Banquet" in the "region-main" "region"
    And I should not see "No category"
    And "Member" "table_row" should appear before "Dinner" "table_row"
    And I am on the "cc1" "Activity" page logged in as "ann"
    And I should see "You already have your Banquet ticket: “Dinner”."
    And I should see "These tickets are for the same thing, so you do not need them: Banquet (free)."
    And "Get free ticket" "button" should exist in the "//div[contains(@class, 'card-body')][contains(., 'Member')]" "xpath_element"

  @javascript
  Scenario: A ticket type says what it is, and shows the details that are switched on
    Given I am on the "cc1" "Activity" page logged in as "teacher1"
    And I follow "Manage ticket types"
    And I set the following fields to these values:
      | Ticket type name                 | Poster fee                  |
      | Description                      | For people with a poster.   |
      | Capacity                         | 10                          |
      | Show the price                   | 0                           |
      | Show how many are left           | 1                           |
      | Show how many one person can have | 1                          |
    And I press "Add ticket type"
    When I am on the "cc1" "Activity" page logged in as "ann"
    Then I should see "For people with a poster." in the "//div[contains(@class, 'card-body')][contains(., 'Poster fee')]" "xpath_element"
    And I should see "10 left" in the "//div[contains(@class, 'card-body')][contains(., 'Poster fee')]" "xpath_element"
    And I should see "One per person" in the "//div[contains(@class, 'card-body')][contains(., 'Poster fee')]" "xpath_element"
    And "//div[contains(@class, 'card-body')][contains(., 'Poster fee')]//strong[.='Free']" "xpath_element" should not exist
    And "//div[contains(@class, 'card-body')][contains(., 'Dinner')]//strong[.='Free']" "xpath_element" should exist

  Scenario: The promo code report shows who redeemed a sponsor's code
    Given I am on the "cc1" "Activity" page logged in as "teacher1"
    And I follow "Manage promo codes"
    And I set the following fields to these values:
      | Promo code         | ACME-STAFF |
      | Sponsor or company | Acme       |
    And I press "Add promo code"
    And I am on the "cc1" "Activity" page logged in as "ann"
    And I set the field "Promo code" to "ACME-STAFF"
    And I press "Redeem"
    When I am on the "cc1" "Activity" page logged in as "teacher1"
    And I follow "Promo code report"
    Then I should see "Acme" in the "Ann Cole" "table_row"
    And I should see "ACME-STAFF" in the "Ann Cole" "table_row"

  @javascript
  Scenario: A ticket type stays listed while the organiser has stopped issuing it
    Given the following "mod_confcheckin > ticket types" exist:
      | confcheckin | name   | capacity |
      | cc1         | Member | 50       |
    And I am on the "cc1" "Activity" page logged in as "teacher1"
    And I follow "Manage ticket types"
    And I should see "0 / 50" in the "Member" "table_row"
    And I should see "/ ∞" in the "Dinner" "table_row"
    When I click on "Can be issued (Member)" "checkbox"
    Then the field "Can be issued (Member)" matches value ""
    And I am on the "cc1" "Activity" page logged in as "ann"
    And I should see "Tickets of this type are not being issued at the moment." in the "//div[contains(@class, 'card-body')][contains(., 'Member')]" "xpath_element"
    And "Get free ticket" "button" should not exist in the "//div[contains(@class, 'card-body')][contains(., 'Member')]" "xpath_element"

  @javascript
  Scenario: Members of several groups get a banquet ticket automatically
    Given the following "groups" exist:
      | name         | course | idnumber |
      | Acme banquet | MOOT27 | acme     |
      | Beta banquet | MOOT27 | beta     |
    And the following "users" exist:
      | username | firstname | lastname | email           |
      | bob      | Bob       | Abe      | bob@example.com |
    And the following "course enrolments" exist:
      | user | course | role    |
      | bob  | MOOT27 | student |
    And the following "group members" exist:
      | user | group |
      | bob  | beta  |
    And I am on the "cc1" "Activity" page logged in as "teacher1"
    And I follow "Manage ticket types"
    When I click on "Edit" "link" in the "Dinner" "table_row"
    And I expand all fieldsets
    And I set the field "Auto-grant via groups" to "Acme banquet, Beta banquet"
    And I press "Save changes"
    Then I should see "Group: Acme banquet" in the "Dinner" "table_row"
    And I should see "Group: Beta banquet" in the "Dinner" "table_row"
    And I am on the "cc1" "Activity" page
    And I follow "Tickets and check-in"
    And I should see "Dinner" in the "Bob Abe" "table_row"

  @javascript
  Scenario: Saving a ticket type keeps an enrolment method that is disabled now
    Given I log in as "teacher1"
    And I add "Self enrolment" enrolment method in "MOOT27" with:
      | Custom instance name | Acme key |
    And I am on the "cc1" "Activity" page
    And I follow "Manage ticket types"
    And I click on "Edit" "link" in the "Dinner" "table_row"
    And I expand all fieldsets
    And I set the field "Auto-grant via enrolment methods" to "Acme key"
    And I press "Save changes"
    And I should see "Enrolment: Acme key" in the "Dinner" "table_row"
    And I am on the "MOOT27" "enrolment methods" page
    And I click on "Disable" "link" in the "Acme key" "table_row"
    When I am on the "cc1" "Activity" page
    And I follow "Manage ticket types"
    And I click on "Edit" "link" in the "Dinner" "table_row"
    And I set the field "Price" to "3000"
    And I press "Save changes"
    Then I should see "3,000" in the "Dinner" "table_row"
    And I should see "Enrolment: Acme key" in the "Dinner" "table_row"
