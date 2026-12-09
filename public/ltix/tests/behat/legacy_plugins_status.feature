@core @core_ltix
Feature: The status report checks for deprecated LTI plugin types
  In order to know when an LTI plugin must be moved to a new plugin type
  As an admin
  I need the status report to say whether any plugin uses a deprecated LTI plugin type

  Scenario: An admin sees the deprecated LTI plugins check with no old plugins installed
    Given I log in as "admin"
    When I navigate to "Reports > System status" in site administration
    Then I should see "Deprecated LTI plugins"
    And I should see "No plugins use a deprecated LTI plugin type"
