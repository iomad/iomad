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

namespace local_iomad\hook;

use core\hook\stoppable_trait;

/**
 * Hook announced by emailtemplate::send() just before an IOMAD template email is queued.
 *
 * A listener can call skip() to stop this one email from being queued; send() then returns true, as it
 * does when a template is disabled. It is announced only after IOMAD's own checks (company found, template
 * enabled for the company), so listeners only see emails that would otherwise be queued. With no listener,
 * nothing changes.
 *
 * Only ids are passed, so listeners can't change the email's content; load records by id if needed.
 *
 * @package    local_iomad
 * @copyright  2026 CloudLearn Ltd
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\core\attribute\label('Allows plugins to stop an IOMAD template email before it is queued.')]
#[\core\attribute\tags('local_iomad', 'email')]
final class before_email_queued implements \Psr\EventDispatcher\StoppableEventInterface {

    use stoppable_trait;

    /**
     * Constructor for the hook.
     *
     * @param string $templatename Template name, for example 'user_added_to_course'.
     * @param int $userid The recipient's user id. IOMAD's special recipients can have a negative id.
     * @param int|null $courseid The course id. For templates with no course, emailtemplate falls back to the
     *                           current page's course, which may be the site course.
     * @param int $companyid The company emailtemplate chose. Often the acting manager's current company, not
     *                       necessarily the recipient's.
     */
    public function __construct(
        /** @var string Template name, for example 'user_added_to_course'. */
        public readonly string $templatename,
        /** @var int The recipient's user id. */
        public readonly int $userid,
        /** @var int|null The course id, if any. */
        public readonly ?int $courseid,
        /** @var int The company id. */
        public readonly int $companyid,
    ) {
    }

    /**
     * Ask IOMAD not to queue this email. Listeners after this one are not called.
     */
    public function skip(): void {
        $this->stop_propagation();
    }

    /**
     * Whether a listener asked for this email to be skipped.
     *
     * @return bool
     */
    public function is_skipped(): bool {
        return $this->isPropagationStopped();
    }
}
