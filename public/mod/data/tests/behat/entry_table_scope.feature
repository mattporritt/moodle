@mod @mod_data
Feature: Entry templates are rendered inside a common wrapper
  In order to keep table styling of entry templates consistent
  As a teacher
  I need every place that displays entries to wrap them in the shared entries container

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Teacher   | 1        | teacher1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    And the following "activities" exist:
      | activity | name               | intro          | course | idnumber |
      | data     | Test database name | Database intro | C1     | data1    |
    And the following "mod_data > fields" exist:
      | database | type     | name       | description |
      | data1    | textarea | Test field | Test field  |
    And the following "mod_data > entries" exist:
      | database | user     | Test field                                             |
      | data1    | teacher1 | <table><tr><td>Cell in field content</td></tr></table> |
    And I am on the "Test database name" "data activity" page logged in as teacher1
    And I navigate to "Templates" in current page administration
    And I set the field "Templates tertiary navigation" to "List view template"
    And I set the field "Enable code editor" to "0"
    And I set the following fields to these values:
      | Header         | <table>                                                      |
      | Repeated entry | <tr><td>[[Test field]]</td><td>##actionsmenu##</td></tr>     |
      | Footer         | </table>                                                     |
    And I click on "Save" "button"
    And I set the field "Templates tertiary navigation" to "Single view template"
    And I set the field "Single view template" to "<table><tr><td>[[Test field]]</td><td>##actionsmenu##</td></tr></table>"
    And I click on "Save" "button"

  @javascript
  Scenario: The list view, single view and delete confirmation wrap the entries in the shared container
    Given I am on the "Test database name" "data activity" page
    # The template table and the table inside the field content are both inside the container.
    Then ".data-entries-content table .data-field-html table" "css_element" should exist
    And I select "Single view" from the "jump" singleselect
    And ".data-entries-content table .data-field-html table" "css_element" should exist
    When I open the action menu in ".data-entries-content" "css_element"
    And I choose "Delete" in the open action menu
    Then I should see "Are you sure you want to delete this entry?"
    And ".data-entries-content table .data-field-html table" "css_element" should exist
