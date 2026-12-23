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

use block_iomad_company_admin\forms\{company_ccu_courses_form, company_groups_form, company_gu_courses_form};

/**
 * The courses are listed as "fullname (shortname)", to tell apart the courses which have the same name.
 *
 * @package   local_iomad
 * @copyright 2026 Eric Falcon
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\company_moodleform::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\company_course_selector_base::class)]
final class course_names_test extends \advanced_testcase {
    /** @var int the company */
    private int $companyid;

    /** @var int its top department */
    private int $departmentid;

    /** @var int[] the courses, all with the same full name, by short name */
    private array $courses = [];

    /**
     * A company with two courses, a licensed one, and a course shared with every company.
     */
    protected function setUp(): void {
        global $CFG, $DB, $SESSION;

        parent::setUp();
        require_once($CFG->dirroot . '/blocks/iomad_company_admin/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();

        $this->companyid = $DB->insert_record('company', (object) [
            'name' => 'Company A',
            'shortname' => 'A',
            'city' => 'Lyon',
            'country' => 'FR',
            'category' => $this->getDataGenerator()->create_category()->id,
        ]);
        $this->departmentid = $DB->insert_record('department', (object) [
            'name' => 'Department of A',
            'shortname' => 'A',
            'company' => $this->companyid,
            'parent' => 0,
        ]);
        $SESSION->currenteditingcompany = $this->companyid;

        foreach (['SAFE-A', 'SAFE-B', 'LICENSED', 'SHARED'] as $shortname) {
            $courseid = $this->getDataGenerator()->create_course([
                'fullname' => 'Safety',
                'shortname' => $shortname,
                'groupmode' => SEPARATEGROUPS,
            ])->id;
            $this->courses[$shortname] = $courseid;
            $DB->delete_records('company_course', ['courseid' => $courseid]);
            $DB->delete_records('iomad_courses', ['courseid' => $courseid]);
            $DB->insert_record('iomad_courses', (object) [
                'courseid' => $courseid,
                'licensed' => (int) ($shortname === 'LICENSED'),
                'shared' => (int) ($shortname === 'SHARED'),
            ]);
            if ($shortname !== 'SHARED') {
                $DB->insert_record('company_course', (object) [
                    'companyid' => $this->companyid,
                    'courseid' => $courseid,
                    'departmentid' => $this->departmentid,
                ]);
            }
        }
    }

    /**
     * Get the menu of courses of a form.
     *
     * @param \moodleform $form
     * @param string $property
     * @return array
     */
    private function menu(\moodleform $form, string $property): array {
        return (new \ReflectionProperty($form, $property))->getValue($form);
    }

    /**
     * The menu used to enrol users has the shared courses, not the licensed ones.
     */
    public function test_enrolment_menu(): void {
        $menu = $this->menu(new company_ccu_courses_form(
            new \moodle_url('/'),
            \context_system::instance(),
            $this->companyid,
            $this->departmentid,
            [],
            0
        ), 'companycourses');

        $this->assertEquals([
            0 => get_string('all'),
            $this->courses['SAFE-A'] => 'Safety (SAFE-A)',
            $this->courses['SAFE-B'] => 'Safety (SAFE-B)',
            $this->courses['SHARED'] => 'Safety (SHARED)',
        ], $menu);
    }

    /**
     * The menus used to manage the groups have a default entry, without a short name.
     */
    public function test_groups_menus(): void {
        foreach ([company_groups_form::class, company_gu_courses_form::class] as $class) {
            $form = new $class(new \moodle_url('/'), \context_system::instance(), $this->companyid, 0);
            $this->assertEquals([
                0 => get_string('noselection', 'form'),
                $this->courses['SAFE-A'] => 'Safety (SAFE-A)',
                $this->courses['SAFE-B'] => 'Safety (SAFE-B)',
                $this->courses['LICENSED'] => 'Safety (LICENSED)',
                $this->courses['SHARED'] => 'Safety (SHARED)',
            ], $this->menu($form, 'courses'));
        }
    }

    /**
     * The selector of the courses of the company shows the short name.
     */
    public function test_company_selector(): void {
        $selector = new \current_company_course_selector('current', [
            'companyid' => $this->companyid,
            'departmentid' => $this->departmentid,
        ]);
        $names = [];
        foreach ($selector->find_courses('') as $courses) {
            $names = array_merge($names, array_column($courses, 'fullname'));
        }
        $this->assertContains('Safety (SAFE-A)', $names);
        $this->assertContains('Safety (SAFE-B)', $names);
    }

    /**
     * The selector of the licensed courses of a user identifies the allocated license, not the course:
     * the id is the one of the record which is deleted when the license is removed.
     */
    public function test_license_selector(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $licenseid = $DB->insert_record('companylicense', (object) [
            'name' => 'License',
            'allocation' => 1,
            'humanallocation' => 1,
            'validlength' => 30,
            'startdate' => time() - DAYSECS,
            'expirydate' => time() + YEARSECS,
            'used' => 1,
            'companyid' => $this->companyid,
        ]);
        $allocationid = $DB->insert_record('companylicense_users', (object) [
            'licenseid' => $licenseid,
            'userid' => $user->id,
            'isusing' => 0,
            'licensecourseid' => $this->courses['LICENSED'],
            'issuedate' => time(),
        ]);
        $this->assertNotEquals($allocationid, $this->courses['LICENSED']);

        $selector = new \current_user_license_course_selector('license', [
            'companyid' => $this->companyid,
            'departmentid' => $this->departmentid,
            'licenseid' => $licenseid,
            'licenses' => true,
            'user' => $user,
        ]);
        $courses = array_values(array_merge(...array_values($selector->find_courses(''))));
        $this->assertCount(1, $courses);
        $this->assertEquals($allocationid, $courses[0]->id);
        $this->assertSame('Safety (LICENSED)', $courses[0]->fullname);
    }
}
