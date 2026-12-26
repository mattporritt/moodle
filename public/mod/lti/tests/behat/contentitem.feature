@mod @mod_lti
Feature: Content-Item support
  In order to easily add activities and content in a course from an external tool
  As a teacher
  I need to utilise a tool that supports the Deep Linking (Content-Item Message) type

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry1    | Teacher1 | teacher1@example.com |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1 | 0 |
    And the following "course enrolments" exist:
      | user | course | role |
      | teacher1 | C1 | editingteacher |
    And the following "mod_lti > tool types" exist:
      | name            | description        | baseurl                                   | coursevisible | state | lti_contentitem |
      | Teaching Tool 1 | Tool 1 description | /ltix/tests/fixtures/tool_provider.php | 2             | 1     | 1               |
    And the following "mod_lti > tool types" exist:
      | name              | baseurl                                    | coursevisible | state | lti_contentitem | lti_resourcekey | lti_password |
      | Deep linking tool | /ltix/tests/fixtures/deep_linking_tool.php | 2             | 1     | 1               | behatkey        | behatsecret  |

  @javascript
  Scenario: Tool that supports Deep Linking should be able to configure a tool via the Select content button
    Given I log in as "teacher1"
    And I am on "Course 1" course homepage with editing mode on
    When I add a "Teaching Tool 1" to section "1" using the activity chooser
    Then "Select content" "button" should be visible
    And the "Select content" "button" should be enabled

  @javascript
  Scenario: Selecting content opens the tool dialogue
    Given I log in as "teacher1"
    And I am on "Course 1" course homepage with editing mode on
    And I add a "Teaching Tool 1" to section "1" using the activity chooser
    When I click on "Select content" "button"
    Then I should see "Select content" in the ".contentitem-modal .modal-title" "css_element"
    And I switch to "contentitem-page-iframe" iframe
    And I should not see "Exception"

  Scenario: Editing the settings for an instance of a tool configured with Deep Linking support
    Given the following "mod_lti > tool instances" exist:
    | name                 | tool            | course |
    | Test tool activity 1 | Teaching Tool 1 | C1     |
    When I am on the "Test tool activity 1" "lti activity editing" page logged in as teacher1
    Then I should see "Select content"
    And the "Select content" "button" should be enabled

  @javascript @_switch_iframe
  Scenario: Selecting one item in the tool fills in the activity
    Given I log in as "teacher1"
    And I am on "Course 1" course homepage with editing mode on
    And I add a "Deep linking tool" to section "1" using the activity chooser
    When I click on "Select content" "button"
    And I press "Return one item" in the LTI content selection dialogue
    Then "Select content" "dialogue" should not exist
    And the field "Activity name" matches value "Chapter 1"
    And I should see "Content selected"
    And I should see "Successfully fetched tool configuration from the selected content."
    And I press "Save and return to course"
    And I should see "Chapter 1" in the "New section" "section"

  @javascript @_switch_iframe
  Scenario: Selecting several items in the tool adds an activity for each
    Given I log in as "teacher1"
    And I am on "Course 1" course homepage with editing mode on
    And I add a "Deep linking tool" to section "1" using the activity chooser
    When I click on "Select content" "button"
    And I press "Return two items" in the LTI content selection dialogue
    Then "Select content" "dialogue" should not exist
    And I should see "The following items will be added to your course"
    And I should see "Successfully fetched tool configuration from the selected content."
    And I should see "Chapter 1"
    And I should see "Chapter 2"
    And "Save and display" "button" should not be visible
    And I press "Save and return to course"
    And I should see "Chapter 1" in the "New section" "section"
    And I should see "Chapter 2" in the "New section" "section"

  @javascript @_switch_iframe
  Scenario: Cancelling in the tool leaves the activity unchanged
    Given I log in as "teacher1"
    And I am on "Course 1" course homepage with editing mode on
    And I add a "Deep linking tool" to section "1" using the activity chooser
    And I set the field "Activity name" to "My activity"
    When I click on "Select content" "button"
    And I press "Cancel selection" in the LTI content selection dialogue
    Then "Select content" "dialogue" should not exist
    And the field "Activity name" matches value "My activity"
    And I should not see "Content selected"
    And I should not see "Successfully fetched tool configuration from the selected content."
    # The dialogue can be opened again.
    And I click on "Select content" "button"
    And "Select content" "dialogue" should be visible

  @javascript @_switch_iframe
  Scenario: An error from the tool is shown to the teacher
    Given I log in as "teacher1"
    And I am on "Course 1" course homepage with editing mode on
    And I add a "Deep linking tool" to section "1" using the activity chooser
    When I click on "Select content" "button"
    And I press "Return an error" in the LTI content selection dialogue
    Then I should see "The tool could not return the content"
    And I should not see "Content selected"
    And I should not see "Successfully fetched tool configuration from the selected content."

  @javascript @_switch_iframe @accessibility
  Scenario: Double-clicking the Select content button opens one dialogue
    Given I log in as "teacher1"
    And I am on "Course 1" course homepage with editing mode on
    And I add a "Deep linking tool" to section "1" using the activity chooser
    When I double-click the LTI "Select content" button
    Then the ".contentitem-modal" "css_element" should meet accessibility standards
    And I press "Return one item" in the LTI content selection dialogue
    And "Select content" "dialogue" should not exist
    And the field "Activity name" matches value "Chapter 1"
