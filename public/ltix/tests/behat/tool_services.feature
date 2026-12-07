@core @core_ltix
Feature: LTI tool management uses the core_ltix web services
  In order to manage reusable LTI tools
  As an admin and as a teacher
  I need the tool management pages to work through the core_ltix web services

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry1    | Teacher1 | teacher1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |

  @javascript
  Scenario: An admin adds a tool type from a cartridge URL
    Given I log in as "admin"
    And I navigate to "Plugins > Activity modules > External tool > Manage tools" in site administration
    When I set the field "url" to local url "/ltix/tests/fixtures/ims_cartridge_basic_lti_link.xml"
    And I press "Add Legacy LTI"
    Then I should see "Enter your consumer key and shared secret"
    And I press "Save changes"
    And I should see "Example tool"

  @javascript
  Scenario: An admin pages through the tool types
    Given 100 "mod_lti > tool types" exist with the following data:
      | name        | Test tool [count]                   |
      | description | Example description [count]         |
      | baseurl     | https://www.example.com/tool[count] |
    And I log in as "admin"
    When I navigate to "Plugins > Activity modules > External tool > Manage tools" in site administration
    Then I should see "Test tool 30"
    And "Test tool 70" "text" should not be visible
    And I click on "2" "link"
    And I should see "Test tool 70"
    And "Test tool 30" "text" should not be visible

  @javascript
  Scenario: A teacher deletes a course tool
    Given the following "mod_lti > course tools" exist:
      | name         | description         | baseurl                          | course |
      | Test tool    | Example description | https://example.com/tool         | C1     |
      | Another tool | Example 123         | https://another.example.com/tool | C1     |
    And I am on the "Course 1" course page logged in as teacher1
    And I navigate to "LTI External tools" in current page administration
    When I open the action menu in "Test tool" "table_row"
    And I choose "Delete" in the open action menu
    Then I should see "This will delete Test tool from the available LTI tools in your course."
    And I click on "Delete" "button" in the "Delete Test tool" "dialogue"
    And I should see "Test tool deleted"
    And I should not see "Test tool" in the "reportbuilder-table" "table"
    And I should see "Another tool" in the "reportbuilder-table" "table"

  @javascript
  Scenario: A teacher toggles whether a site tool is shown in the activity chooser
    Given the following "mod_lti > tool types" exist:
      | name            | baseurl                                | coursevisible | state |
      | Teaching Tool 1 | /ltix/tests/fixtures/tool_provider.php | 2             | 1     |
    And I log in as "teacher1"
    And I am on "Course 1" course homepage with editing mode on
    And I open the activity chooser
    And I should see "Teaching Tool 1" in the ".modal-body" "css_element"
    And I click on "Close" "button" in the ".modal-dialog" "css_element"
    And I navigate to "LTI External tools" in current page administration
    When I click on "Don't show in activity chooser" "field" in the "Teaching Tool 1" "table_row"
    And I am on "Course 1" course homepage
    And I open the activity chooser
    Then I should not see "Teaching Tool 1" in the ".modal-body" "css_element"
