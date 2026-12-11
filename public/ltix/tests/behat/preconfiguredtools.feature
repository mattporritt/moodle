@core @core_ltix
Feature: Manage the preconfigured tools lists
  In order to review the preconfigured tools
  As an admin
  I need to switch between the tool states and sort the tool lists

  Background:
    Given the following "mod_lti > tool types" exist:
      | name       | baseurl                                | state |
      | Beta tool  | /ltix/tests/fixtures/tool_provider.php | 1     |
      | Alpha tool | /ltix/tests/fixtures/tool_provider.php | 1     |
      | Gamma tool | /ltix/tests/fixtures/tool_provider.php | 1     |
      | Delta tool | /ltix/tests/fixtures/tool_provider.php | 2     |
    And I log in as "admin"
    And I navigate to "LTI > Manage tools" in site administration
    And I follow "Manage preconfigured tools"

  @javascript
  Scenario: The active tools are listed by name and can be re-sorted
    Then "Alpha tool" "text" should appear before "Beta tool" "text"
    And "Beta tool" "text" should appear before "Gamma tool" "text"
    And I click on "Tool name" "button" in the "#lti_configured_tools" "css_element"
    And "Gamma tool" "text" should appear before "Beta tool" "text"
    And "Beta tool" "text" should appear before "Alpha tool" "text"

  @javascript
  Scenario: Switch between the tool state tabs
    Then "Alpha tool" "text" should be visible
    And "Delta tool" "text" should not be visible
    And I click on "Pending" "link" in the "[data-region='ltix-tool-types']" "css_element"
    And "Delta tool" "text" should be visible
    And "Alpha tool" "text" should not be visible
    And I click on "Rejected" "link" in the "[data-region='ltix-tool-types']" "css_element"
    And I should see "There are no rejected external tools."
    And I click on "Active" "link" in the "[data-region='ltix-tool-types']" "css_element"
    And "Alpha tool" "text" should be visible
