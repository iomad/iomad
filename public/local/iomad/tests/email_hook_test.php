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

namespace local_iomad\tests;

use advanced_testcase;
use local_iomad\emailtemplate;
use local_iomad\hook\before_email_queued;

/**
 * Tests for the before_email_queued hook announced by emailtemplate::send().
 *
 * @package   local_iomad
 * @copyright 2026 CloudLearn Ltd
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(emailtemplate::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(before_email_queued::class)]
final class email_hook_test extends advanced_testcase {

    /**
     * Create a company, a course in it and a user in it.
     *
     * @return array [company, course, user]
     */
    private function setup_company_course_user(): array {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $generator = $this->getDataGenerator()->get_plugin_generator('local_iomad');
        $company = $generator->create_company();
        $course = $generator->create_course((object) ['companyid' => $company->id]);
        $userid = $generator->create_iomad_user([], $company->id);
        $user = $DB->get_record('user', ['id' => $userid], '*', MUST_EXIST);
        return [$company, $course, $user];
    }

    /**
     * Count queued emails of one template for one user.
     *
     * @param string $templatename
     * @param int $userid
     * @return int
     */
    private function queued(string $templatename, int $userid): int {
        global $DB;
        return $DB->count_records('local_iomad_emails', ['templatename' => $templatename, 'userid' => $userid]);
    }

    /**
     * A listener that doesn't skip sees the email's details, and the email is queued as before.
     */
    public function test_listener_sees_details_and_email_is_queued(): void {
        $this->resetAfterTest();
        [$company, $course, $user] = $this->setup_company_course_user();

        $seen = [];
        \core\di::get(\core\hook\manager::class)->phpunit_redirect_hook(
            before_email_queued::class,
            function (before_email_queued $hook) use (&$seen): void {
                $seen[] = $hook;
            }
        );

        $result = emailtemplate::send('user_added_to_course',
            ['course' => $course, 'user' => $user, 'company' => $company]);

        $this->assertTrue((bool) $result);
        $this->assertCount(1, $seen);
        $this->assertSame('user_added_to_course', $seen[0]->templatename);
        $this->assertSame((int) $user->id, $seen[0]->userid);
        $this->assertSame((int) $course->id, $seen[0]->courseid);
        $this->assertSame((int) $company->id, $seen[0]->companyid);
        $this->assertFalse($seen[0]->is_skipped());
        $this->assertSame(1, $this->queued('user_added_to_course', $user->id));
    }

    /**
     * A course given as an id or a numeric string reaches the hook as the same int.
     */
    public function test_course_id_forms(): void {
        $this->resetAfterTest();
        [$company, $course, $user] = $this->setup_company_course_user();

        $seen = [];
        \core\di::get(\core\hook\manager::class)->phpunit_redirect_hook(
            before_email_queued::class,
            function (before_email_queued $hook) use (&$seen): void {
                $seen[] = $hook->courseid;
            }
        );

        emailtemplate::send('user_added_to_course', ['course' => (int) $course->id, 'user' => $user, 'company' => $company]);
        emailtemplate::send('user_added_to_course', ['course' => (string) $course->id, 'user' => $user, 'company' => $company]);

        $this->assertSame([(int) $course->id, (int) $course->id], $seen);
    }

    /**
     * A listener that calls skip() stops the email from being queued, and send() still reports success.
     */
    public function test_skip_stops_the_email(): void {
        $this->resetAfterTest();
        [$company, $course, $user] = $this->setup_company_course_user();

        \core\di::get(\core\hook\manager::class)->phpunit_redirect_hook(
            before_email_queued::class,
            function (before_email_queued $hook): void {
                if ($hook->templatename === 'user_added_to_course') {
                    $hook->skip();
                }
            }
        );

        $result = emailtemplate::send('user_added_to_course',
            ['course' => $course, 'user' => $user, 'company' => $company]);

        $this->assertTrue($result);
        $this->assertSame(0, $this->queued('user_added_to_course', $user->id));
    }

    /**
     * Skipping one template leaves other templates alone.
     */
    public function test_skip_is_per_email(): void {
        $this->resetAfterTest();
        [$company, $course, $user] = $this->setup_company_course_user();

        \core\di::get(\core\hook\manager::class)->phpunit_redirect_hook(
            before_email_queued::class,
            function (before_email_queued $hook): void {
                if ($hook->templatename === 'user_added_to_course') {
                    $hook->skip();
                }
            }
        );

        emailtemplate::send('user_added_to_course', ['course' => $course, 'user' => $user, 'company' => $company]);
        emailtemplate::send('completion_course_user', ['course' => $course, 'user' => $user, 'company' => $company]);

        $this->assertSame(0, $this->queued('user_added_to_course', $user->id));
        $this->assertSame(1, $this->queued('completion_course_user', $user->id));
    }

    /**
     * In the loop form each recipient is announced separately.
     */
    public function test_loop_form_announces_each_recipient(): void {
        global $DB;
        $this->resetAfterTest();
        [$company, $course, $user] = $this->setup_company_course_user();
        $generator = $this->getDataGenerator()->get_plugin_generator('local_iomad');
        $user2 = $DB->get_record('user', ['id' => $generator->create_iomad_user([], $company->id)]);

        $seen = [];
        \core\di::get(\core\hook\manager::class)->phpunit_redirect_hook(
            before_email_queued::class,
            function (before_email_queued $hook) use (&$seen, $user2): void {
                $seen[] = $hook->userid;
                if ($hook->userid === (int) $user2->id) {
                    $hook->skip();
                }
            }
        );

        emailtemplate::send('user_added_to_course', ['course' => $course, 'company' => $company],
            [['user' => $user], ['user' => $user2]]);

        $this->assertSame([(int) $user->id, (int) $user2->id], $seen);
        $this->assertSame(1, $this->queued('user_added_to_course', $user->id));
        $this->assertSame(0, $this->queued('user_added_to_course', $user2->id));
    }

    /**
     * An email IOMAD had already decided not to send (template disabled for the company) is not announced.
     */
    public function test_not_announced_when_template_disabled(): void {
        global $DB;
        $this->resetAfterTest();
        [$company, $course, $user] = $this->setup_company_course_user();
        // Disable the template for the company, as the company's email template screen does.
        $conditions = ['companyid' => $company->id, 'name' => 'user_added_to_course'];
        if ($DB->record_exists('local_iomad_email_templates', $conditions)) {
            $DB->set_field('local_iomad_email_templates', 'disabled', 1, $conditions);
        } else {
            $DB->insert_record('local_iomad_email_templates', (object) ($conditions + [
                'disabled' => 1,
                'disabledmanager' => 0,
                'disabledsupervisor' => 0,
            ]));
        }

        $seen = 0;
        \core\di::get(\core\hook\manager::class)->phpunit_redirect_hook(
            before_email_queued::class,
            function () use (&$seen): void {
                $seen++;
            }
        );

        emailtemplate::send('user_added_to_course', ['course' => $course, 'user' => $user, 'company' => $company]);

        $this->assertSame(0, $seen);
        $this->assertSame(0, $this->queued('user_added_to_course', $user->id));
    }
}
