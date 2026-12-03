@qtype @qtype_stack @javascript
Feature: Move steps between the available list and a Parsons proof
  Scenario: Return a proof step by dragging with forceFallback enabled
    Given I set up STACK using the PHPUnit configuration
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "users" exist:
      | username | firstname |
      | teacher  | Teacher   |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | C1     | editingteacher |
    And the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | C1        | Test questions |
    And the following "question" exists:
      | questioncategory | Test questions |
      | qtype            | stack          |
      | name             | Proof steps    |
      | template         | test1          |
      | questiontext     | [[parsons]]{"steps":{"a":"First step","b":"Second step"},"options":{"forceFallback":true}}[[/parsons]] |
    When I am on the "Proof steps" "core_question > preview" page logged in as teacher
    And I switch to "stack-iframe-1" iframe
    And I drag "[data-id='a']" "css_element" and I drop it in ".usedList" "css_element"
    Then ".usedList [data-id='a']" "css_element" should exist
    When I drag "[data-id='a']" "css_element" and I drop it in "[data-id='b']" "css_element"
    Then "#availableList [data-id='a']" "css_element" should exist
