@block @block_openbook
Feature: Tests for additional text field in Openbook resource folder
  In order to use Openbook resource folder files in a quiz, enhanced by free text
  As a user
  I need to see the files, and also the rendered additional text

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email            |
      | teacher1 | Teacher   | 1        | teacher1@asd.com |
      | student1 | Student   | 1        | student1@asd.com |
    And the following "courses" exist:
      | fullname | shortname | category | startdate     |
      | Course 1 | C1        | 0        | ##yesterday## |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the following "activities" exist:
      | activity | course | name                       | maxbytes | filesarepersonal | obtainteacherapproval |
      | openbook | C1     | Openbook resource folder 1 | 8388608  | 1                | 0                     |
    And the following "activities" exist:
      | activity | course | name   | idnumber | showblocks |
      | quiz     | C1     | Quiz 1 | q1       | 1          |
    And the following "question categories" exist:
      | contextlevel    | reference | name                     |
      | Activity module | q1        | Test questions of Quiz 1 |
    And the following "questions" exist:
      | questioncategory         | qtype     | name |
      | Test questions of Quiz 1 | truefalse | TF1  |
    And quiz "Quiz 1" contains the following questions:
      | question | page |
      | TF1      | 1    |
    And the following "blocks" exist:
      | blockname | contextlevel    | reference | pagetypepattern | defaultregion | title                          | openbook                   |
      | openbook  | Activity module | q1        | mod-quiz-*      | side-pre      | Openbook resource folder files | Openbook resource folder 1 |

  @javascript
  Scenario: The additional text is rendered underneath the files links for teachers and students
    Given I am on the "Quiz 1" "mod_quiz > View" page logged in as teacher1
    And the "multilang" filter is "on"
    And the "multilang" filter applies to "content and headings"
    And I turn editing mode on
    When I configure the "Openbook resource folder files" block
    And I set the field "Take files from this Openbook resource folder" to "Openbook resource folder 1"
    And I set the field "Additional text" to "<span class=\"multilang\" lang=\"en\">Use this to translate:</span><span class=\"multilang\" lang=\"de\">Nutze dies um zu übersetzen:</span> <a href=\"https://dict.leo.org\" target=\"_blank\">dict.leo.org</a>"
    And I press "Save changes"
    Then I should see "Use this to translate:" in the "Openbook resource folder files" "block"
    But I should not see "Nutze dies um zu übersetzen:" in the "Openbook resource folder files" "block"
    And ".block_openbook-additionaltext" "css_element" should exist in the "Openbook resource folder files" "block"
    And I log out
    And I am on the "Quiz 1" "quiz activity" page logged in as student1
    And I press "Attempt quiz"
    Then "Openbook resource folder files" "block" should exist
    And I should see "Use this to translate:" in the "Openbook resource folder files" "block"
    But I should not see "Nutze dies um zu übersetzen:" in the "Openbook resource folder files" "block"

  @javascript
  Scenario: No additional text is shown when the field is left empty
    Given I am on the "Quiz 1" "mod_quiz > View" page logged in as teacher1
    And I turn editing mode on
    When I configure the "Openbook resource folder files" block
    And I set the field "Take files from this Openbook resource folder" to "Openbook resource folder 1"
    And I press "Save changes"
    Then "Openbook resource folder files" "block" should exist
    And ".block_openbook-additionaltext" "css_element" should not exist in the "Openbook resource folder files" "block"
    And I log out
    And I am on the "Quiz 1" "quiz activity" page logged in as student1
    And I press "Attempt quiz"
    And "Openbook resource folder files" "block" should exist
    And ".block_openbook-additionaltext" "css_element" should not exist in the "Openbook resource folder files" "block"

  @javascript
  Scenario: The additional text is preserved when the block configuration form is reopened and saved again
    Given I am on the "Quiz 1" "mod_quiz > View" page logged in as teacher1
    And I turn editing mode on
    When I configure the "Openbook resource folder files" block
    And I set the field "Take files from this Openbook resource folder" to "Openbook resource folder 1"
    And I set the field "Additional text" to "Keep me after reopening"
    And I press "Save changes"
    Then I should see "Keep me after reopening" in the "Openbook resource folder files" "block"
    # Reopen the configuration form (this triggers set_data()) and save it again without changing the text.
    # Previously set_data() emptied the editor, so saving here wiped the stored text.
    And I configure the "Openbook resource folder files" block
    And I press "Save changes"
    And "Openbook resource folder files" "block" should exist
    And I should see "Keep me after reopening" in the "Openbook resource folder files" "block"
    And ".block_openbook-additionaltext" "css_element" should exist in the "Openbook resource folder files" "block"
    And I log out
    And I am on the "Quiz 1" "quiz activity" page logged in as student1
    And I press "Attempt quiz"
    And I should see "Keep me after reopening" in the "Openbook resource folder files" "block"

  @javascript
  Scenario: The additional text editor does not allow adding files or images
    Given I am on the "Quiz 1" "mod_quiz > View" page logged in as teacher1
    And I turn editing mode on
    When I configure the "Openbook resource folder files" block
    Then "Additional text" "field" should exist
    But "Image" "button" should not exist
    And "Multimedia" "button" should not exist
    And "Media manager" "button" should not exist
