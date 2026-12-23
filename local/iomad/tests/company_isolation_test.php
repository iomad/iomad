<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_iomad;

/**
 * Tests for what the users of each company can reach.
 *
 * @package    local_iomad
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\company::class)]
final class company_isolation_test extends \advanced_testcase {
    /** @var int[] The companies, A and B. */
    private array $companies = [];

    /** @var int[] The top department of each company. */
    private array $departments = [];

    /** @var \stdClass[] The users, by the companies they belong to. */
    private array $users = [];

    /**
     * Two companies, with users of the first one, of the second one, of both and of none.
     */
    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();
        foreach (['A', 'B'] as $name) {
            $this->companies[$name] = $DB->insert_record('company', (object) [
                'name' => 'Company ' . $name,
                'shortname' => $name,
                'city' => 'Lyon',
                'country' => 'FR',
                'category' => $this->getDataGenerator()->create_category()->id,
            ]);
            $this->departments[$name] = $this->create_department($name, 0);
        }
        foreach (['A', 'B', 'both', 'none', 'manager'] as $name) {
            $this->users[$name] = $this->getDataGenerator()->create_user();
        }
        $this->assign('A', 'A');
        $this->assign('B', 'B');
        $this->assign('both', 'A', ['lastused' => 2000]);
        $this->assign('both', 'B', ['lastused' => 1000]);
        $this->assign('manager', 'A', ['managertype' => 1]);
    }

    /**
     * Create a department.
     *
     * @param string $company
     * @param int $parentid
     * @return int
     */
    private function create_department(string $company, int $parentid): int {
        global $DB;

        return $DB->insert_record('department', (object) [
            'name' => 'Department of ' . $company,
            'shortname' => $company . $parentid,
            'company' => $this->companies[$company],
            'parent' => $parentid,
        ]);
    }

    /**
     * Assign a user to a company.
     *
     * @param string $user
     * @param string $company
     * @param array $record
     */
    private function assign(string $user, string $company, array $record = []): void {
        global $DB;

        $DB->insert_record('company_users', (object) ($record + [
            'companyid' => $this->companies[$company],
            'userid' => $this->users[$user]->id,
            'departmentid' => $this->departments[$company],
        ]));
    }

    /**
     * Someone who belongs to several companies comes back to the one used last.
     */
    public function test_company_used_last(): void {
        global $DB, $SESSION;

        $userid = $this->users['both']->id;
        $this->assertEquals($this->companies['A'], \company::by_userid($userid, true)->id);
        $this->assertEquals($this->companies['A'], \iomad::is_company_user($this->users['both']));

        // A company which was never used comes after the others.
        $DB->set_field('company_users', 'lastused', null, ['userid' => $userid, 'companyid' => $this->companies['A']]);
        $this->assertEquals($this->companies['B'], \company::by_userid($userid, true)->id);
        $this->assertEquals($this->companies['B'], \iomad::is_company_user($this->users['both']));

        // The company chosen for the session is kept.
        $this->setUser($this->users['both']);
        $SESSION->currenteditingcompany = $this->companies['A'];
        $this->assertEquals($this->companies['A'], \iomad::get_my_companyid(\context_system::instance()));
    }

    /**
     * Someone who does not belong to a company does not get one.
     */
    public function test_no_company(): void {
        $this->assertFalse(\company::by_userid($this->users['none']->id, true));
        $this->assertFalse(\iomad::is_company_user($this->users['none']));
        $this->setUser($this->users['none']);
        $this->assertEquals(0, \iomad::get_my_companyid(\context_system::instance()));
    }

    /**
     * The managers only reach the users of their company.
     */
    public function test_managed_users(): void {
        $this->setUser($this->users['manager']);
        $expected = [$this->users['A']->id, $this->users['both']->id, $this->users['manager']->id];
        $this->assertEqualsCanonicalizing($expected, array_keys(\company::get_my_users($this->companies['A'])));
        $this->assertEqualsCanonicalizing($expected, explode(',', \company::get_my_users_list($this->companies['A'])));
        $this->assertSame([], \company::get_my_users($this->companies['B']));
        $this->assertSame('', \company::get_my_users_list(0));

        $this->assertTrue(\company::check_can_manage($this->users['A']->id));
        $this->assertTrue(\company::check_can_manage($this->users['both']->id));
        $this->assertFalse(\company::check_can_manage($this->users['B']->id));
        $this->assertFalse(\company::check_can_manage($this->users['none']->id));
    }

    /**
     * The managed users can be limited to a department.
     */
    public function test_managed_users_of_a_department(): void {
        global $DB;

        $departmentid = $this->create_department('A', $this->departments['A']);
        $DB->set_field('company_users', 'departmentid', $departmentid, ['userid' => $this->users['A']->id]);

        $this->setUser($this->users['manager']);
        $this->assertEquals([$this->users['A']->id], array_keys(\company::get_my_users($this->companies['A'], $departmentid)));
        $this->assertCount(3, \company::get_my_users($this->companies['A'], $this->departments['A']));
    }

    /**
     * The courses of the other companies are hidden, not the shared ones nor those without a company.
     */
    public function test_visible_courses(): void {
        global $DB;

        $courses = [];
        $list = [];
        foreach (['A', 'B', 'shared', 'free'] as $name) {
            $course = $this->getDataGenerator()->create_course();
            $courses[$name] = $course->id;
            $list[$course->id] = $course;
            $DB->delete_records('company_course', ['courseid' => $course->id]);
            $DB->delete_records('iomad_courses', ['courseid' => $course->id]);
        }
        foreach (['A' => 'A', 'B' => 'B', 'shared' => 'A'] as $name => $company) {
            $DB->insert_record('company_course', (object) [
                'companyid' => $this->companies[$company],
                'courseid' => $courses[$name],
                'departmentid' => $this->departments[$company],
            ]);
            $DB->insert_record('iomad_courses', (object) ['courseid' => $courses[$name], 'shared' => (int) ($name === 'shared')]);
        }

        $this->setUser($this->users['A']);
        $expected = [$courses['A'], $courses['shared'], $courses['free']];
        $this->assertEqualsCanonicalizing($expected, array_keys(\iomad::iomad_filter_courses($list)));
        $this->setUser($this->users['B']);
        $expected = [$courses['B'], $courses['shared'], $courses['free']];
        $this->assertEqualsCanonicalizing($expected, array_keys(\iomad::iomad_filter_courses($list)));
        $this->setAdminUser();
        $this->assertCount(4, \iomad::iomad_filter_courses($list));
    }

    /**
     * The course category of a company is only for its users.
     */
    public function test_visible_category(): void {
        global $DB;

        $categoryid = $DB->get_field('company', 'category', ['id' => $this->companies['A']]);
        $category = (object) ['id' => $categoryid];
        foreach (['A' => true, 'both' => true, 'B' => false, 'none' => false] as $name => $expected) {
            $this->setUser($this->users[$name]);
            $this->assertSame($expected, \iomad::iomad_check_category($category), $name);
        }
    }
}
