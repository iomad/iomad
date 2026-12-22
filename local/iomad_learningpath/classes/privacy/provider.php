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

namespace local_iomad_learningpath\privacy;

use context_user;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy Subsystem implementation for local_iomad_learningpath.
 *
 * The data is held in the context of the user.
 *
 * @package    local_iomad_learningpath
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Return the fields which contain personal data.
     *
     * @param collection $collection a reference to the collection to use to store the metadata.
     * @return collection the updated collection of metadata items.
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(
            'iomad_learningpathuser',
            [
                'pathid' => 'privacy:metadata:users:pathid',
                'userid' => 'privacy:metadata:users:userid',
            ],
            'privacy:metadata:users'
        );

        $collection->add_database_table(
            'competency_templatelearnpath',
            [
                'templateid' => 'privacy:metadata:templates:templateid',
                'learningpathid' => 'privacy:metadata:templates:pathid',
                'timecreated' => 'privacy:metadata:templates:timecreated',
                'timemodified' => 'privacy:metadata:templates:timemodified',
                'usermodified' => 'privacy:metadata:templates:usermodified',
            ],
            'privacy:metadata:templates'
        );

        return $collection;
    }

    /**
     * Does the user have any data in this plugin?
     *
     * @param int $userid
     * @return bool
     */
    private static function has_user_data(int $userid): bool {
        global $DB;

        return $DB->record_exists('iomad_learningpathuser', ['userid' => $userid]) ||
            $DB->record_exists('competency_templatelearnpath', ['usermodified' => $userid]);
    }

    /**
     * Get the list of contexts that contain user information for the specified user.
     *
     * @param int $userid the userid.
     * @return contextlist the list of contexts containing user info for the user.
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        if (self::has_user_data($userid)) {
            $contextlist->add_user_context($userid);
        }

        return $contextlist;
    }

    /**
     * Get the list of users who have data within a context.
     *
     * @param userlist $userlist The userlist containing the list of users who have data in this context/plugin combination.
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();

        if ($context instanceof context_user && self::has_user_data($context->instanceid)) {
            $userlist->add_user($context->instanceid);
        }
    }

    /**
     * Export personal data for the given approved_contextlist. User and context information is contained within the contextlist.
     *
     * @param approved_contextlist $contextlist a list of contexts approved for export.
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;

        $userid = $contextlist->get_user()->id;
        $context = context_user::instance($userid);
        if (!in_array($context->id, $contextlist->get_contextids())) {
            return;
        }

        $paths = $DB->get_records_sql(
            "SELECT lpu.id, lpu.pathid, lp.name
               FROM {iomad_learningpathuser} lpu
               JOIN {iomad_learningpath} lp ON lp.id = lpu.pathid
              WHERE lpu.userid = :userid
           ORDER BY lpu.id",
            ['userid' => $userid]
        );
        $templates = $DB->get_records('competency_templatelearnpath', ['usermodified' => $userid], 'id');
        foreach ($templates as $template) {
            $template->timecreated = transform::datetime($template->timecreated);
            $template->timemodified = transform::datetime($template->timemodified);
        }

        if ($paths || $templates) {
            writer::with_context($context)->export_data(
                [get_string('pluginname', 'local_iomad_learningpath')],
                (object) ['learningpaths' => array_values($paths), 'templates' => array_values($templates)]
            );
        }
    }

    /**
     * Delete all data for all users in the specified context.
     *
     * @param \context $context the context to delete in.
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        if ($context instanceof context_user) {
            self::delete_user_data($context->instanceid);
        }
    }

    /**
     * Delete all user data for the specified user, in the specified contexts.
     *
     * @param approved_contextlist $contextlist a list of contexts approved for deletion.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof context_user && $context->instanceid == $userid) {
                self::delete_user_data($userid);
            }
        }
    }

    /**
     * Delete multiple users within a single context.
     *
     * @param approved_userlist $userlist The approved context and user information to delete information for.
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        $context = $userlist->get_context();

        if ($context instanceof context_user && in_array($context->instanceid, $userlist->get_userids())) {
            self::delete_user_data($context->instanceid);
        }
    }

    /**
     * Remove a user from the learning paths, and from the history of the learning plan template links.
     *
     * @param int $userid
     */
    private static function delete_user_data(int $userid): void {
        global $DB;

        $DB->delete_records('iomad_learningpathuser', ['userid' => $userid]);
        // The link itself is not personal data, so it is kept.
        $DB->set_field('competency_templatelearnpath', 'usermodified', 0, ['usermodified' => $userid]);
    }
}
