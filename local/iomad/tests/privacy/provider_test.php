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

namespace local_iomad\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;

/**
 * Tests for the privacy providers of the IOMAD plugins which hold their data in the user context.
 *
 * @package    local_iomad
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
final class provider_test extends provider_testcase {
    /** @var string[] The tested providers. */
    private const PROVIDERS = [
        'local_iomad' => \local_iomad\privacy\provider::class,
        'block_iomad_approve_access' => \block_iomad_approve_access\privacy\provider::class,
        'block_iomad_commerce' => \block_iomad_commerce\privacy\provider::class,
        'block_iomad_microlearning' => \block_iomad_microlearning\privacy\provider::class,
        'local_report_user_logins' => \local_report_user_logins\privacy\provider::class,
        'local_report_user_license_allocations' => \local_report_user_license_allocations\privacy\provider::class,
        'local_iomad_track' => \local_iomad_track\privacy\provider::class,
        'local_email' => \local_email\privacy\provider::class,
    ];

    /** @var string[] The tables with one record for each user. */
    private const TABLES = ['company_users', 'local_iomad_track', 'email', 'local_report_user_logins'];

    /**
     * Create the data of two users.
     *
     * @return array [first user, second user]
     */
    private function create_data(): array {
        global $DB;

        $this->resetAfterTest();
        $users = [$this->getDataGenerator()->create_user(), $this->getDataGenerator()->create_user()];
        foreach (self::TABLES as $table) {
            $DB->delete_records($table);
        }
        foreach ($users as $user) {
            $now = time();
            $DB->insert_record('company_users', (object) ['companyid' => 1, 'userid' => $user->id, 'departmentid' => 1]);
            $DB->insert_record('companylicense_users', (object) ['licenseid' => 1, 'userid' => $user->id]);
            $DB->insert_record('email', (object) [
                'modifiedtime' => $now,
                'subject' => 'Subject',
                'body' => 'Body',
                'userid' => $user->id,
            ]);
            $DB->insert_record('local_report_user_logins', (object) [
                'userid' => $user->id,
                'created' => $now,
                'modifiedtime' => $now,
            ]);
            $trackid = $DB->insert_record('local_iomad_track', (object) ['courseid' => 1, 'userid' => $user->id, 'companyid' => 1]);
            $DB->insert_record('local_iomad_track_certs', (object) ['trackid' => $trackid, 'filename' => 'certificate.pdf']);
            get_file_storage()->create_file_from_string([
                'contextid' => \context_user::instance($user->id)->id,
                'component' => 'local_iomad_track',
                'filearea' => 'issue',
                'itemid' => $trackid,
                'filepath' => '/',
                'filename' => 'certificate.pdf',
            ], 'PDF');
        }

        return $users;
    }

    /**
     * Check which users still have data.
     *
     * @param \stdClass[] $users
     * @param \stdClass[] $deletedusers
     */
    private function assert_users_left(array $users, array $deletedusers): void {
        global $DB;

        $userids = array_column($users, 'id');
        foreach (self::TABLES as $table) {
            $this->assertEqualsCanonicalizing($userids, $DB->get_fieldset_select($table, 'userid', '1 = 1'), $table);
        }
        $this->assertEquals(count($users), $DB->count_records('local_iomad_track_certs'));
        // The license allocations are anonymised.
        $this->assertEquals(count($deletedusers), $DB->count_records('companylicense_users', ['userid' => -1]));

        foreach ([1 => $users, 0 => $deletedusers] as $count => $list) {
            foreach ($list as $user) {
                $context = \context_user::instance($user->id);
                $files = get_file_storage()->get_area_files($context->id, 'local_iomad_track', 'issue', false, 'id', false);
                $this->assertCount($count, $files);
            }
        }
    }

    /**
     * The users are found, and their data is exported.
     */
    public function test_find_and_export(): void {
        [$user1] = $this->create_data();
        $usercontext = \context_user::instance($user1->id);

        foreach (self::PROVIDERS as $component => $provider) {
            $userlist = new userlist($usercontext, $component);
            $provider::get_users_in_context($userlist);
            $expected = in_array($component, [
                'block_iomad_approve_access',
                'block_iomad_commerce',
                'block_iomad_microlearning',
                'local_report_user_license_allocations',
            ]) ? [] : [$user1->id];
            $this->assertEquals($expected, $userlist->get_userids(), $component);

            $contextids = $provider::get_contexts_for_userid($user1->id)->get_contextids();
            $provider::export_user_data(new approved_contextlist($user1, $component, $contextids));
        }
        $this->assertTrue(writer::with_context(\context_system::instance())->has_any_data());
    }

    /**
     * Deleting the data of another kind of context never deletes the data of the users.
     */
    public function test_delete_data_for_all_users_in_other_contexts(): void {
        $users = $this->create_data();
        $course = $this->getDataGenerator()->create_course();

        foreach (self::PROVIDERS as $provider) {
            $provider::delete_data_for_all_users_in_context(\context_system::instance());
            $provider::delete_data_for_all_users_in_context(\context_course::instance($course->id));
        }

        $this->assert_users_left($users, []);
    }

    /**
     * Only the data of the user of the context is deleted.
     */
    public function test_delete_data_for_all_users_in_context(): void {
        [$user1, $user2] = $this->create_data();

        foreach (self::PROVIDERS as $provider) {
            $provider::delete_data_for_all_users_in_context(\context_user::instance($user1->id));
        }

        $this->assert_users_left([$user2], [$user1]);
    }

    /**
     * Only the data of the requested user is deleted.
     */
    public function test_delete_data_for_user(): void {
        [$user1, $user2] = $this->create_data();

        foreach (self::PROVIDERS as $component => $provider) {
            $contextids = $provider::get_contexts_for_userid($user1->id)->get_contextids();
            $provider::delete_data_for_user(new approved_contextlist($user1, $component, $contextids));
        }

        $this->assert_users_left([$user2], [$user1]);
    }

    /**
     * Only the data of the requested users is deleted.
     */
    public function test_delete_data_for_users(): void {
        [$user1, $user2] = $this->create_data();
        $context = \context_user::instance($user1->id);

        foreach (self::PROVIDERS as $component => $provider) {
            $provider::delete_data_for_users(new approved_userlist($context, $component, [$user1->id]));
        }

        $this->assert_users_left([$user2], [$user1]);
    }
}
