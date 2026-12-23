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
 * Tests for the IOMAD context levels.
 *
 * @package    local_iomad
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\core\context\company::class)]
final class context_test extends \advanced_testcase {
    /**
     * The maintenance of the contexts, which is run by cron, works with the IOMAD context levels.
     */
    public function test_context_maintenance(): void {
        global $DB;

        $this->resetAfterTest();
        $companyid = $DB->insert_record('company', (object) [
            'name' => 'Company',
            'shortname' => 'company',
            'city' => 'Paris',
            'country' => 'FR',
            'theme' => 'boost',
        ]);

        \core\context_helper::create_instances();
        $contextid = $DB->get_field('context', 'id', ['contextlevel' => 13, 'instanceid' => $companyid], MUST_EXIST);
        \core\context_helper::build_all_paths(true);
        $path = $DB->get_field('context', 'path', ['id' => $contextid]);
        $this->assertEquals('/' . SYSCONTEXTID . '/' . $contextid, $path);

        $DB->delete_records('company', ['id' => $companyid]);
        \core\context_helper::cleanup_instances();
        $this->assertFalse($DB->record_exists('context', ['id' => $contextid]));
        $this->assertTrue($DB->record_exists('context', ['id' => SYSCONTEXTID]));
    }

    /**
     * The paths of the custom pages are rebuilt.
     */
    public function test_custom_page_paths(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $page = (object) ['name' => 'Page', 'parent' => 0, 'usercreated' => 2, 'timecreated' => time()];
        $parentid = $DB->insert_record('local_iomadcustompages', $page);
        $page->parent = $parentid;
        $childid = $DB->insert_record('local_iomadcustompages', $page);

        \core\context_helper::create_instances(CONTEXT_CUSTOMPAGE);
        \core\context_helper::build_all_paths();

        $contexts = $DB->get_records('context', ['contextlevel' => CONTEXT_CUSTOMPAGE], '', 'instanceid, id, path, depth');
        $parentpath = '/' . SYSCONTEXTID . '/' . $contexts[$parentid]->id;
        $this->assertEquals([$parentpath, 2], [$contexts[$parentid]->path, $contexts[$parentid]->depth]);
        $childpath = $parentpath . '/' . $contexts[$childid]->id;
        $this->assertEquals([$childpath, 3], [$contexts[$childid]->path, $contexts[$childid]->depth]);
    }

    /**
     * The levels match the constants.
     */
    public function test_levels(): void {
        $this->assertSame(CONTEXT_CUSTOMPAGE, \local_iomadcustompage\custom_context\context_iomadcustompage::LEVEL);
        $this->assertSame(CONTEXT_COMPANY, \core\context\company::LEVEL);
        $this->assertSame([CONTEXT_SYSTEM], \core\context\company::get_possible_parent_levels());
    }

    /**
     * Someone who is not logged in does not manage any user.
     */
    public function test_check_can_manage_not_logged_in(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser(0);
        $this->assertFalse(\company::check_can_manage($user->id));
    }
}
