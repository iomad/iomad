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

use context_module;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy Subsystem implementation for mod_iomadcertificate.
 *
 * @package    mod_iomadcertificate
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
            'iomadcertificate_issues',
            [
                'userid' => 'privacy:metadata:issues:userid',
                'iomadcertificateid' => 'privacy:metadata:issues:iomadcertificateid',
                'code' => 'privacy:metadata:issues:code',
                'timecreated' => 'privacy:metadata:issues:timecreated',
            ],
            'privacy:metadata:issues'
        );
        $collection->add_subsystem_link('core_files', [], 'privacy:metadata:files');

        return $collection;
    }

    /**
     * Get the list of contexts that contain user information for the specified user.
     *
     * @param int $userid the userid.
     * @return contextlist the list of contexts containing user info for the user.
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $sql = "SELECT ctx.id
                  FROM {iomadcertificate_issues} ci
                  JOIN {modules} m ON m.name = :modname
                  JOIN {course_modules} cm ON cm.instance = ci.iomadcertificateid AND cm.module = m.id
                  JOIN {context} ctx ON ctx.instanceid = cm.id AND ctx.contextlevel = :contextlevel
                 WHERE ci.userid = :userid";

        $contextlist = new contextlist();
        $contextlist->add_from_sql($sql, [
            'modname' => 'iomadcertificate',
            'contextlevel' => CONTEXT_MODULE,
            'userid' => $userid,
        ]);

        return $contextlist;
    }

    /**
     * Get the list of users who have data within a context.
     *
     * @param userlist $userlist The userlist containing the list of users who have data in this context/plugin combination.
     */
    public static function get_users_in_context(userlist $userlist) {
        if ($certificateid = self::get_certificateid($userlist->get_context())) {
            $userlist->add_from_sql(
                'userid',
                'SELECT userid FROM {iomadcertificate_issues} WHERE iomadcertificateid = :certificateid',
                ['certificateid' => $certificateid]
            );
        }
    }

    /**
     * Export personal data for the given approved_contextlist. User and context information is contained within the contextlist.
     *
     * @param approved_contextlist $contextlist a list of contexts approved for export.
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;

        $user = $contextlist->get_user();
        foreach ($contextlist->get_contexts() as $context) {
            if (!$certificateid = self::get_certificateid($context)) {
                continue;
            }

            $issues = $DB->get_records(
                'iomadcertificate_issues',
                ['iomadcertificateid' => $certificateid, 'userid' => $user->id],
                'id',
                'id, code, timecreated'
            );
            if (!$issues) {
                continue;
            }

            $writer = writer::with_context($context);
            foreach ($issues as $issue) {
                $issue->timecreated = transform::datetime($issue->timecreated);
                $writer->export_area_files([], 'mod_iomadcertificate', 'issue', $issue->id);
            }

            $data = helper::get_context_data($context, $user);
            $data->issues = array_values($issues);
            $writer->export_data([], $data);
            helper::export_context_files($context, $user);
        }
    }

    /**
     * Delete all data for all users in the specified context.
     *
     * @param \context $context the context to delete in.
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;

        if ($certificateid = self::get_certificateid($context)) {
            get_file_storage()->delete_area_files($context->id, 'mod_iomadcertificate', 'issue');
            $DB->delete_records('iomadcertificate_issues', ['iomadcertificateid' => $certificateid]);
        }
    }

    /**
     * Delete all user data for the specified user, in the specified contexts.
     *
     * @param approved_contextlist $contextlist a list of contexts approved for deletion.
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            self::delete_issues($context, [$contextlist->get_user()->id]);
        }
    }

    /**
     * Delete multiple users within a single context.
     *
     * @param approved_userlist $userlist The approved context and user information to delete information for.
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        self::delete_issues($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Delete the certificates issued to some users, along with their files.
     *
     * @param \context $context
     * @param int[] $userids
     */
    private static function delete_issues(\context $context, array $userids): void {
        global $DB;

        $certificateid = self::get_certificateid($context);
        if (!$certificateid || !$userids) {
            return;
        }

        [$usersql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $select = "iomadcertificateid = :certificateid AND userid {$usersql}";
        $params['certificateid'] = $certificateid;

        $fs = get_file_storage();
        foreach ($DB->get_fieldset_select('iomadcertificate_issues', 'id', $select, $params) as $issueid) {
            $fs->delete_area_files($context->id, 'mod_iomadcertificate', 'issue', $issueid);
        }
        $DB->delete_records_select('iomadcertificate_issues', $select, $params);
    }

    /**
     * Get the ID of the certificate a context belongs to.
     *
     * @param \context $context
     * @return int 0 if this is not the context of an existing certificate.
     */
    private static function get_certificateid(\context $context): int {
        if (!$context instanceof context_module) {
            return 0;
        }

        $cm = get_coursemodule_from_id('iomadcertificate', $context->instanceid);
        return $cm ? (int) $cm->instance : 0;
    }
}
