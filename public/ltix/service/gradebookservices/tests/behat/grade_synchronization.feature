@core @core_ltix @ltixservice_gradebookservices
Feature: Configure the LTI Assignment and Grade Services for a tool
  In order to let a tool synchronise grades
  As an admin
  I need to set the grade services option of a tool and have it saved

  Background:
    Given I log in as "admin"
    And I navigate to "Plugins > Activity modules > External tool > Manage tools" in site administration

  @javascript
  Scenario: Set the grade services option of a tool and change it
    When I follow "configure a tool manually"
    And I set the field "Tool name" to "Grade tool"
    And I set the field "Tool URL" to local url "/ltix/tests/fixtures/tool_provider.php"
    And I set the field "LTI version" to "LTI 1.3"
    And I expand all fieldsets
    And I set the field "IMS LTI Assignment and Grade Services" to "Use this service for grade sync and column management"
    And I press "Save changes"
    Then I should see "Grade tool"
    And I follow "Edit"
    And I expand all fieldsets
    And the field "IMS LTI Assignment and Grade Services" matches value "Use this service for grade sync and column management"
    And I set the field "IMS LTI Assignment and Grade Services" to "Do not use this service"
    And I press "Save changes"
    And I follow "Edit"
    And I expand all fieldsets
    And the field "IMS LTI Assignment and Grade Services" matches value "Do not use this service"
