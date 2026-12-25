@core @core_ltix
Feature: Configure tool types
  In order to allow teachers to add external LTI tools
  As an admin
  I need to be able to add, remove and configure tool types

  Background:
    Given I log in as "admin"
    And I navigate to "LTI > Manage tools" in site administration

  @javascript
  Scenario: Add a tool type from a cartridge URL
    When I set the field "url" to local url "/ltix/tests/fixtures/ims_cartridge_basic_lti_link.xml"
    And I press "Add Legacy LTI"
    Then I should see "Enter your consumer key and shared secret"
    And I press "Save changes"
    And I should see "Example tool"

  @javascript
  Scenario: Add a tool type by passing a cartridge URL to the manage tools page
    When I visit the LTI manage tools page with the cartridge URL "/ltix/tests/fixtures/ims_cartridge_basic_lti_link.xml"
    Then I should see "Example tool"

  @javascript
  Scenario: Delete a tool type from the manage tools page
    Given I visit the LTI manage tools page with the cartridge URL "/ltix/tests/fixtures/ims_cartridge_basic_lti_link.xml"
    And I should see "Example tool"
    When I click on "Delete" "link"
    Then I should see "Are you sure you want to delete this preconfigured tool?" in the "Delete" "dialogue"
    And I click on "Delete" "button" in the "Delete" "dialogue"
    And I should not see "Example tool"

  @javascript
  Scenario: Delete an external tool registration from the manage tools page
    Given the following "mod_lti > tool proxies" exist:
      | lti_registrationname |
      | Example registration |
    And I reload the page
    And I should see "Example registration"
    When I click on "Delete" "link"
    And I click on "Delete" "button" in the "Delete" "dialogue"
    Then I should not see "Example registration"

  @javascript
  Scenario: Close the delete dialogue of a tool type without choosing an option
    Given I visit the LTI manage tools page with the cartridge URL "/ltix/tests/fixtures/ims_cartridge_basic_lti_link.xml"
    And I should see "Example tool"
    When I click on "Delete" "link"
    And I press the escape key
    And I click on "Delete" "link"
    And I click on "Close" "button" in the "Delete" "dialogue"
    And I click on "Delete" "link"
    Then I should see "Are you sure you want to delete this preconfigured tool?" in the "Delete" "dialogue"
    And I should see "Example tool"

  @javascript
  Scenario: Close the delete dialogue of an external tool registration without choosing an option
    Given the following "mod_lti > tool proxies" exist:
      | lti_registrationname |
      | Example registration |
    And I reload the page
    And I should see "Example registration"
    When I click on "Delete" "link"
    And I press the escape key
    And I click on "Delete" "link"
    And I click on "Close" "button" in the "Delete" "dialogue"
    And I click on "Delete" "link"
    Then I should see "Are you sure you want to delete this preconfigured tool?" in the "Delete" "dialogue"
    And I should see "Example registration"

  @javascript
  Scenario: Try to add a non-existent cartridge
    When I set the field "url" to local url "/ltix/tests/fixtures/nonexistent.xml"
    And I press "Add Legacy LTI"
    Then I should see "Enter your consumer key and shared secret"
    And I press "Save changes"
    And I should see "Failed to create new tool. Please check the URL and try again."

  @javascript
  Scenario: Attempt to add a tool type from a configuration URL, then cancel
    When I set the field "url" to local url "/ltix/tests/fixtures/tool_provider.php"
    And I press "Add Legacy LTI"
    Then I should see "Cancel"
    And I press "cancel-external-registration"
