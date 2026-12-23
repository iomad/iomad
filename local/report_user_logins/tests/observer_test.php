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

namespace local_report_user_logins;

/**
 * Tests for the observer of the user logins report.
 *
 * @package    local_report_user_logins
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(observer::class)]
final class observer_test extends \advanced_testcase {
    /**
     * A user only ever has one record, even if the event is triggered again.
     */
    public function test_user_created_twice(): void {
        global $DB;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $DB->delete_records('local_report_user_logins', ['userid' => $user->id]);

        $event = \core\event\user_created::create_from_userid($user->id);
        observer::user_created($event);
        observer::user_created($event);

        $this->assertEquals(1, $DB->count_records('local_report_user_logins', ['userid' => $user->id]));
    }
}
