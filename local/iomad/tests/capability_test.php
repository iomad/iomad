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
 * Tests for the IOMAD changes to the permission checks.
 *
 * @package    local_iomad
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\iomad::class)]
final class capability_test extends \advanced_testcase {
    /**
     * The permissions of the requested user are checked, and not those of the current user.
     */
    public function test_has_any_capability_of_another_user(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $capabilities = ['moodle/course:update', 'moodle/course:manageactivities'];

        $this->setUser($teacher);
        $this->assertTrue(has_any_capability($capabilities, $context));
        $this->assertTrue(has_any_capability($capabilities, $context, $teacher));
        $this->assertFalse(has_any_capability($capabilities, $context, $student));
        $this->assertFalse(has_any_capability($capabilities, $context, $student->id));

        $this->setUser($student);
        $this->assertFalse(has_any_capability($capabilities, $context));
        $this->assertTrue(has_any_capability($capabilities, $context, $teacher));

        // The permissions of the administrators can be ignored.
        $this->setAdminUser();
        $this->assertTrue(has_any_capability($capabilities, $context));
        $this->assertFalse(has_any_capability($capabilities, $context, null, false));
    }
}
