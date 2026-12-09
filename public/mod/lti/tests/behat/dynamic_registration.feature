@mod @mod_lti
Feature: Register a tool using LTI dynamic registration
  In order to add an LTI 1.3 tool without configuring it by hand
  As a tool
  I need to register through the dynamic registration endpoint with a registration token

  @javascript
  Scenario: A new tool registers and is listed for the admin
    Given I log in as "admin"
    When a tool registers itself as "Dynamic registration tool" using the LTI dynamic registration endpoint
    And I navigate to "Plugins > Activity modules > External tool > Manage tools" in site administration
    Then I should see "Dynamic registration tool"
