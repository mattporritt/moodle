@mod @mod_lti
Feature: The old mod_lti course tool URLs keep working
  In order to keep existing links and bookmarks working
  As a teacher
  I need the old mod_lti course tool pages to answer in place, as the core_ltix pages do

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Terry1    | Teacher1 | teacher1@example.com |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
    And the following config values are set as admin:
      | debug        | 32767 |
      | debugdisplay | 1     |

  Scenario: The old course tools URL shows the course tools page with the navigation item highlighted
    Given the following "mod_lti > tool types" exist:
      | name         | description         | baseurl                   | coursevisible | state |
      | Example tool | Tool is in the list | https://example.com/tool1 | 2             | 1     |
    When I am on the "C1" "mod_lti > Old course tools" page logged in as teacher1
    Then I should see "LTI External tools" in the "region-main" "region"
    And I should see "Example tool" in the "reportbuilder-table" "table"
    And I should see "Add tool"
    And "//nav[contains(@class, 'moremenu')]//a[contains(@class, 'active')][contains(., 'LTI External tools')]" "xpath_element" should exist
    And I should not see "Debugging"
    And I should not see "Exception"

  Scenario: The old add tool URL shows the add tool form with the navigation item highlighted
    When I am on the "C1" "mod_lti > Old add tool" page logged in as teacher1
    Then I should see "Add new LTI External tool" in the "region-main" "region"
    And I should see "Tool name"
    And "//nav[contains(@class, 'moremenu')]//a[contains(@class, 'active')][contains(., 'LTI External tools')]" "xpath_element" should exist
    And I should not see "Debugging"
    And I should not see "Exception"
    And I set the following fields to these values:
      | Tool name | Added at the old URL        |
      | Tool URL  | https://example.com/oldurl  |
    And I press "Save changes"
    And I should see "Added at the old URL added"
    And I should see "Added at the old URL" in the "reportbuilder-table" "table"
