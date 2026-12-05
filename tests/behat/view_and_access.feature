@mod @mod_confprogram
Feature: Each role sees the Conference Program pages its capabilities allow
  In order to vet a conference programme
  As an organiser or a reviewer
  I need to reach my own pages and nobody else's

  Background:
    Given the following "courses" exist:
      | fullname         | shortname |
      | MoodleMoot 2027  | MOOT      |
    And the following "users" exist:
      | username  | firstname | lastname  |
      | organiser | Emi       | Kobayashi |
      | reviewer  | Keiko     | Tanaka    |
      | student1  | Hiroshi   | Sato      |
    And the following "course enrolments" exist:
      | user      | course | role           |
      | organiser | MOOT   | editingteacher |
      | reviewer  | MOOT   | teacher        |
      | student1  | MOOT   | student        |
    And the following "activities" exist:
      | activity        | course | idnumber | name              |
      | confsubmissions | MOOT   | subs1    | Call for papers   |
      | confprogram     | MOOT   | prog1    | Programme vetting |

  Scenario: The organiser reaches the Assign reviewers page from the activity
    Given I am on the "prog1" "Activity" page logged in as "organiser"
    Then I should see "My review queue"
    And I should see "Decision report"
    And I should see "Unvetted submissions"
    When I follow "Assign reviewers"
    Then I should see "Assign reviewers" in the "region-main" "region"

  Scenario: A reviewer sees the review queue but no organiser pages
    Given I am on the "prog1" "Activity" page logged in as "reviewer"
    Then I should see "My review queue"
    And I should not see "Assign reviewers"
    And I should not see "Decision report"
    And I should not see "Unvetted submissions"

  Scenario: A student sees none of the review pages
    Given I am on the "prog1" "Activity" page logged in as "student1"
    Then I should not see "My review queue"
    And I should not see "Assign reviewers"
    And I should not see "Decision report"
