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
 * Tests for the choice of the company of a user.
 *
 * @package    local_iomad
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(company::class)]
final class company_order_test extends \advanced_testcase {
    /**
     * Someone who belongs to several companies comes back to the one used last.
     */
    public function test_company_used_last(): void {
        global $DB;

        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $companies = [];
        foreach (['first' => null, 'recent' => 2000, 'old' => 1000, 'never' => null] as $name => $lastused) {
            $companies[$name] = $DB->insert_record('local_iomad_companies', (object) [
                'name' => $name,
                'shortname' => $name,
                'city' => 'Lyon',
                'country' => 'FR',
            ]);
            $DB->insert_record('local_iomad_company_users', (object) [
                'companyid' => $companies[$name],
                'userid' => $user->id,
                'departmentid' => 0,
                'lastused' => $lastused,
            ]);
        }

        $this->assertEquals($companies['recent'], company::by_userid($user->id, true)->id);
        $this->assertEquals($companies['recent'], iomad::is_company_user($user));
    }
}
