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

namespace mod_iomadcertificate\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;

/**
 * Tests for the privacy provider of the certificates.
 *
 * @package    mod_iomadcertificate
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(provider::class)]
final class provider_test extends provider_testcase {
    /**
     * Create an activity with the data of two users.
     *
     * @return array [context, first user, second user]
     */
    private function create_data(): array {
        global $DB;

        $this->resetAfterTest();
        $user1 = $this->getDataGenerator()->create_user();
        $user2 = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        $certificate = $this->getDataGenerator()->create_module('iomadcertificate', ['course' => $course->id]);
        $context = \context_module::instance($certificate->cmid);
        foreach ([$user1, $user2] as $user) {
            $issueid = $DB->insert_record('iomadcertificate_issues', (object) [
                'iomadcertificateid' => $certificate->id,
                'userid' => $user->id,
                'code' => 'CODE' . $user->id,
                'timecreated' => time(),
            ]);
            get_file_storage()->create_file_from_string([
                'contextid' => $context->id,
                'component' => 'mod_iomadcertificate',
                'filearea' => 'issue',
                'itemid' => $issueid,
                'filepath' => '/',
                'filename' => 'certificate.pdf',
            ], 'PDF');
        }

        return [$context, $user1, $user2];
    }

    /**
     * Get the IDs of the users with data.
     *
     * @return int[]
     */
    private function remaining_users(): array {
        global $DB;
        return array_map('intval', $DB->get_fieldset_select('iomadcertificate_issues', 'userid', '1 = 1 ORDER BY userid'));
    }

    /**
     * The contexts and the users are found, and the data is exported.
     */
    public function test_find_and_export(): void {
        [$context, $user1, $user2] = $this->create_data();

        $contextlist = provider::get_contexts_for_userid($user1->id);
        $this->assertEquals([$context->id], $contextlist->get_contextids());

        $userlist = new userlist($context, 'mod_iomadcertificate');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$user1->id, $user2->id], $userlist->get_userids());

        provider::export_user_data(new approved_contextlist($user1, 'mod_iomadcertificate', [$context->id]));
        $data = writer::with_context($context)->get_data([]);
        $this->assertCount(1, $data->issues);
        $this->assertCount(1, writer::with_context($context)->get_files([]));
    }

    /**
     * Only the data of the requested user is deleted.
     */
    public function test_delete_data_for_user(): void {
        [$context, $user1, $user2] = $this->create_data();

        // The other contexts are ignored, even those of deleted activities.
        $orphan = $this->create_orphaned_context();
        $contextids = [\context_system::instance()->id, $orphan->id, $context->id];
        provider::delete_data_for_user(new approved_contextlist($user1, 'mod_iomadcertificate', $contextids));

        $this->assertEquals([$user2->id], $this->remaining_users());
        $this->assertCount(1, get_file_storage()->get_area_files($context->id, 'mod_iomadcertificate', 'issue', false, 'id', false));
    }

    /**
     * Only the data of the requested users is deleted.
     */
    public function test_delete_data_for_users(): void {
        [$context, $user1, $user2] = $this->create_data();

        provider::delete_data_for_users(new approved_userlist($context, 'mod_iomadcertificate', [$user2->id]));

        $this->assertEquals([$user1->id], $this->remaining_users());
    }

    /**
     * Only the data of the requested context is deleted.
     */
    public function test_delete_data_for_all_users_in_context(): void {
        [$context, $user1, $user2] = $this->create_data();

        provider::delete_data_for_all_users_in_context(\context_system::instance());
        provider::delete_data_for_all_users_in_context($this->create_orphaned_context());
        $this->assertEquals([$user1->id, $user2->id], $this->remaining_users());

        provider::delete_data_for_all_users_in_context($context);
        $this->assertEmpty($this->remaining_users());
        $this->assertCount(0, get_file_storage()->get_area_files($context->id, 'mod_iomadcertificate', 'issue', false, 'id', false));
    }

    /**
     * Create the context of an activity which no longer exists.
     *
     * @return \context_module
     */
    private function create_orphaned_context(): \context_module {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $page = $this->getDataGenerator()->create_module('page', ['course' => $course->id]);
        $context = \context_module::instance($page->cmid);
        $DB->delete_records('course_modules', ['id' => $page->cmid]);

        return $context;
    }
}
