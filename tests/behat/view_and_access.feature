@mod @mod_confprogram
Feature: Each role sees the Conference program pages its capabilities allow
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

  Scenario: The organiser sorts the decision report by title and hides the Track column
    Given the following "mod_confprogram > submissions" exist:
      | confsubmissions | title      | track       | user     |
      | subs1           | Zebra talk | Development | student1 |
      | subs1           | Apple talk | Teaching    | student1 |
    And I am on the "prog1" "Activity" page logged in as "organiser"
    And I follow "Decision report"
    When I click on "Title" "link" in the "mod_confprogram-decisions-table" "table"
    Then "Apple talk" "text" should appear before "Zebra talk" "text"
    And I click on "Title" "link" in the "mod_confprogram-decisions-table" "table"
    And "Zebra talk" "text" should appear before "Apple talk" "text"
    And I should see "Development" in the "mod_confprogram-decisions-table" "table"
    And I click on "Hide Track" "link"
    And I should not see "Development" in the "mod_confprogram-decisions-table" "table"
    And I click on "Show Track" "link"
    And I should see "Development" in the "mod_confprogram-decisions-table" "table"

  Scenario: A reviewer sorts the self-select list in the review queue by track
    Given the following "activities" exist:
      | activity    | course | idnumber | name                | allocationmethod |
      | confprogram | MOOT   | prog2    | Self-select vetting | selfselect       |
    And the following "mod_confprogram > submissions" exist:
      | confsubmissions | title      | track       | user     |
      | subs1           | Apple talk | Teaching    | student1 |
      | subs1           | Zebra talk | Development | student1 |
    And I am on the "prog2" "Activity" page logged in as "reviewer"
    And I follow "My review queue"
    When I click on "Track" "link" in the "mod_confprogram-selfselect" "table"
    Then "Zebra talk" "text" should appear before "Apple talk" "text"
    And I click on "Track" "link" in the "mod_confprogram-selfselect" "table"
    And "Apple talk" "text" should appear before "Zebra talk" "text"
