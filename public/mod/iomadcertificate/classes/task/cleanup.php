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

namespace mod_iomadcertificate\task;

/**
 * Garbage disposal for IOMAD certificate
 *
 * @package   mod_iomadcertificate
 * @copyright 2026 E-Learn Design Ltd. https://www.e-leandesign.co.uk
 * @author    Derick Turner
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup extends \core\task\scheduled_task {

    /**
     * Get a descriptive name for this task (shown to admins).
     *
     * @return string
     */
    public function get_name() {
        return get_string('cleanup_task', 'mod_iomadcertificate');
    }

    /**
     * Execute method.
     */
    public function execute() {
        global $CFG;
        require_once($CFG->dirroot . '/mod/iomadcertificate/locallib.php');

        iomadcertificate_cleanup();
    }
}
