@mod @mod_lti @core_grades @javascript
Feature: Grade analysis opens the submission of the graded user
  In order to review a student's external tool submission
  As a teacher
  I need the grade analysis launch to identify the student in every launch container

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Teacher   | One      |
      | student1 | Student   | One      |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |

  Scenario Outline: Grade analysis of a student's grade sends that student in the launch
    Given the following "mod_lti > course tools" exist:
      | name      | course | baseurl                                                  | lti_launchcontainer | lti_ltiversion | lti_initiatelogin                                        | lti_redirectionuris                                      |
      | Test tool | C1     | #wwwroot#/mod/lti/tests/fixtures/launch_display_tool.php | <container>         | <version>      | #wwwroot#/mod/lti/tests/fixtures/launch_display_tool.php | #wwwroot#/mod/lti/tests/fixtures/launch_display_tool.php |
    And the following "mod_lti > tool instances" exist:
      | name          | tool      | course |
      | Tool activity | Test tool | C1     |
    And I am on the "Course 1" "grades > Grader report > View" page logged in as "teacher1"
    And I turn editing mode on
    And I give the grade "70.00" to the user "Student One" for the grade item "Tool activity"
    And I press "Save changes"
    And I turn editing mode off
    And I click on grade menu "Tool activity" for user "student1"
    When I choose "Grade analysis" in the open action menu
    And <switch>
    Then I should see "Message type: <messagetype>"
    And I should see "For user: Student One"

    Examples:
      | version | container | switch                              | messagetype                |
      | 1.3.0   | 2         | I switch to "contentframe" iframe   | LtiSubmissionReviewRequest |
      | 1.3.0   | 3         | I switch to "contentframe" iframe   | LtiSubmissionReviewRequest |
      | 1.3.0   | 4         | I switch to a second window         | LtiSubmissionReviewRequest |
      | 1.3.0   | 5         | I wait until the page is ready      | LtiSubmissionReviewRequest |
      | LTI-1p0 | 4         | I switch to a second window         | basic-lti-launch-request   |
      | LTI-1p0 | 5         | I wait until the page is ready      | basic-lti-launch-request   |

  Scenario Outline: Viewing the tool results from the column header sends a normal launch with no user
    Given the following "mod_lti > course tools" exist:
      | name      | course | baseurl                                                  | lti_launchcontainer | lti_ltiversion | lti_initiatelogin                                        | lti_redirectionuris                                      |
      | Test tool | C1     | #wwwroot#/mod/lti/tests/fixtures/launch_display_tool.php | <container>         | <version>      | #wwwroot#/mod/lti/tests/fixtures/launch_display_tool.php | #wwwroot#/mod/lti/tests/fixtures/launch_display_tool.php |
    And the following "mod_lti > tool instances" exist:
      | name          | tool      | course |
      | Tool activity | Test tool | C1     |
    And I am on the "Course 1" "grades > Grader report > View" page logged in as "teacher1"
    And I click on grade item menu "Tool activity" of type "gradeitem" on "grader" page
    When I choose "View External tool results" in the open action menu
    And <switch>
    Then I should see "Message type: <messagetype>"
    And I should see "For user: none"

    Examples:
      | version | container | switch                              | messagetype              |
      | 1.3.0   | 2         | I switch to "contentframe" iframe   | LtiResourceLinkRequest   |
      | 1.3.0   | 3         | I switch to "contentframe" iframe   | LtiResourceLinkRequest   |
      | 1.3.0   | 4         | I switch to a second window         | LtiResourceLinkRequest   |
      | 1.3.0   | 5         | I wait until the page is ready      | LtiResourceLinkRequest   |
      | LTI-1p0 | 5         | I wait until the page is ready      | basic-lti-launch-request |
