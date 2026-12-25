@core @core_ltix
Feature: Register an external tool registration
  In order to use an LTI 2 tool
  As an admin
  I need to be able to start the registration of the tool

  Scenario: Starting the registration of a new external tool registration
    Given I log in as "admin"
    And I navigate to "LTI > Manage tools" in site administration
    And I follow "Manage external tool registrations"
    And I follow "Configure a new external tool registration"
    And I set the field "Tool provider name" to "Proxy tool"
    And I set the field "Registration URL" to local url "/ltix/tests/fixtures/tool_provider.php"
    And I set the field "Capabilities" to "basic-lti-launch-request"
    And I set the field "Services" to "Tool Settings"
    And I press "Save changes"
    And I should see "Proxy tool"
    When I follow "Register"
    Then I should see "External tool registration" in the "#region-main" "css_element"
