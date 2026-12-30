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

  Scenario Outline: Grade analysis sends the graded user in the launch
    Given the following "mod_lti > course tools" exist:
      | name      | baseurl                   | course | lti_resourcekey | lti_password | lti_launchcontainer |
      | Test tool | https://example.com/tool/ | C1     | key             | secret       | <container>         |
    And the following "mod_lti > tool instances" exist:
      | name          | tool      | course | debuglaunch |
      | Tool activity | Test tool | C1     | 1           |
    And I am on the "Course 1" "grades > Grader report > View" page logged in as "teacher1"
    And I turn editing mode on
    And I give the grade "70.00" to the user "Student One" for the grade item "Tool activity"
    And I press "Save changes"
    And I turn editing mode off
    And I click on grade menu "Tool activity" for user "student1"
    When I choose "Grade analysis" in the open action menu
    And <switch>
    And I follow "Toggle debug data"
    Then I should see "for_user_id"

    Examples:
      | container | switch                         |
      | 5         | I wait until the page is ready |
      | 4         | I switch to a second window    |
