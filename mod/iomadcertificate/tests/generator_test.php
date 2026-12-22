<?php
// This file is part of the Certificate module for Moodle - http://moodle.org/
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

namespace mod_iomadcertificate;

/**
 * IOMAD certificate activity
 *
 * @package   mod_iomadcertificate
 * @copyright 2021 Derick Turner
 * @author    Derick Turner
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// This plugin is based on code originally created as mod_certificate by Mark Nelson <markn@moodle.com>.

defined('MOODLE_INTERNAL') || die();

class generator_test extends \advanced_testcase {
    public function test_generator() {
        global $DB;

        $this->resetAfterTest(true);

        $this->assertEquals(0, $DB->count_records('iomadcertificate'));

        $course = $this->getDataGenerator()->create_course();

        /** @var mod_iomadcertificate_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_iomadcertificate');
        $this->assertInstanceOf('mod_iomadcertificate_generator', $generator);
        $this->assertEquals('iomadcertificate', $generator->get_modulename());

        $generator->create_instance(array('course' => $course->id));
        $generator->create_instance(array('course' => $course->id));
        $iomadcertificate = $generator->create_instance(array('course' => $course->id));
        $this->assertEquals(3, $DB->count_records('iomadcertificate'));

        $cm = get_coursemodule_from_instance('iomadcertificate', $iomadcertificate->id);
        $this->assertEquals($iomadcertificate->id, $cm->instance);
        $this->assertEquals('iomadcertificate', $cm->modname);
        $this->assertEquals($course->id, $cm->course);

        $context = \context_module::instance($cm->id);
        $this->assertEquals($iomadcertificate->cmid, $context->instanceid);
    }
}
