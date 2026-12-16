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

namespace block_iomad_company_admin;

use advanced_testcase;
use block_iomad_company_admin\forms\company_users_course_form;
use local_iomad\company;
use local_iomad\custom_context\context_company;

/**
 * Tests for the user course allocation form (company_users_course_form).
 *
 * @package   block_iomad_company_admin
 * @copyright 2026 CloudLearn Ltd
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(company_users_course_form::class)]
final class company_users_course_form_test extends advanced_testcase {

    /**
     * Enrol a user on one course through the form, as pressing "Enrol" does, and return the queued email.
     *
     * @param bool $visible whether the course is visible
     * @return array [course, queued email record]
     */
    private function enrol_through_form(bool $visible): array {
        global $CFG, $DB, $SESSION;
        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->libdir . '/formslib.php');

        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_iomad');
        $company = $generator->create_company();
        $companyrec = $DB->get_record('local_iomad_companies', ['id' => $company->id], '*', MUST_EXIST);
        $course = company::create_course((object) [
            'category' => $companyrec->coursecategoryid ?: $CFG->defaultrequestcategory,
            'fullname' => 'Access course',
            'shortname' => 'access1',
            'visible' => $visible ? 1 : 0,
            'selfenrol' => 0,
        ], new company($company->id));
        $course = $DB->get_record('course', ['id' => $course->id], '*', MUST_EXIST);
        $userid = $generator->create_iomad_user([], $company->id);
        $SESSION->currenteditingcompany = $company->id;

        $_POST = [
            'add' => 1,
            'sesskey' => sesskey(),
            'potentialusercourses' => [$course->id],
        ];
        $form = new company_users_course_form(
            new \moodle_url('/blocks/iomad_company_admin/company_users_course_form.php'),
            context_company::instance($company->id),
            $company->id,
            0,
            $userid
        );
        $form->process();
        $_POST = [];

        $this->assertTrue(is_enrolled(\context_course::instance($course->id), $userid));
        $email = $DB->get_record('local_iomad_emails',
            ['templatename' => 'user_added_to_course', 'userid' => $userid, 'courseid' => $course->id], '*', MUST_EXIST);
        return [$course, $email];
    }

    /**
     * A hidden course's enrolment email uses the course name as stored, without the selector's labels.
     */
    public function test_hidden_course_email_has_plain_course_name(): void {
        $this->resetAfterTest();
        [$course, $email] = $this->enrol_through_form(false);

        $this->assertStringContainsString($course->fullname, $email->subject);
        $this->assertStringNotContainsString(get_string('hidden', 'badges'), $email->subject);
        $this->assertStringNotContainsString('(' . $course->shortname . ')', $email->subject);
        $this->assertStringNotContainsString(get_string('hidden', 'badges'), $email->body);
    }

    /**
     * A visible course's enrolment email doesn't get the short name added to the course name.
     */
    public function test_visible_course_email_has_plain_course_name(): void {
        $this->resetAfterTest();
        [$course, $email] = $this->enrol_through_form(true);

        $this->assertStringContainsString($course->fullname, $email->subject);
        $this->assertStringNotContainsString('(' . $course->shortname . ')', $email->subject);
    }
}
