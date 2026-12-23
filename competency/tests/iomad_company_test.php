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

namespace core_competency;

/**
 * Tests for the IOMAD company restrictions of the competencies.
 *
 * @package    core_competency
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(user_competency_plan::class)]
final class iomad_company_test extends \advanced_testcase {
    /**
     * The competencies of a plan are limited to the frameworks of the company, in the order of the plan.
     */
    public function test_list_competencies_of_company_user(): void {
        global $DB;

        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_competency');
        $user = $this->getDataGenerator()->create_user();
        $companyid = $DB->insert_record('company', (object) [
            'name' => 'Company',
            'shortname' => 'company',
            'city' => 'Paris',
            'country' => 'FR',
            'theme' => 'boost',
        ]);
        $DB->insert_record('company_users', (object) [
            'companyid' => $companyid,
            'userid' => $user->id,
            'departmentid' => 0,
        ]);

        $framework = $generator->create_framework();
        $otherframework = $generator->create_framework();
        $DB->insert_record('company_comp_frameworks', (object) [
            'companyid' => $companyid,
            'frameworkid' => $framework->get('id'),
        ]);

        $first = $generator->create_competency(['competencyframeworkid' => $framework->get('id')]);
        $second = $generator->create_competency(['competencyframeworkid' => $framework->get('id')]);
        $other = $generator->create_competency(['competencyframeworkid' => $otherframework->get('id')]);
        $plan = $generator->create_plan(['userid' => $user->id]);
        foreach ([$second, $other, $first] as $sortorder => $competency) {
            $generator->create_user_competency_plan([
                'userid' => $user->id,
                'planid' => $plan->get('id'),
                'competencyid' => $competency->get('id'),
                'sortorder' => $sortorder,
            ]);
        }

        $listids = function () use ($plan, $user): array {
            $competencies = user_competency_plan::list_competencies($plan->get('id'), $user->id);
            return array_values(array_map(fn($competency) => $competency->get('id'), $competencies));
        };
        $this->assertEquals([$second->get('id'), $other->get('id'), $first->get('id')], $listids());

        $this->setUser($user);
        $this->assertEquals([$second->get('id'), $first->get('id')], $listids());

        // Nothing is shown when the company does not have any framework.
        $DB->delete_records('company_comp_frameworks');
        $this->assertSame([], $listids());
    }

    /**
     * The permissions of a user without a company can be checked.
     */
    public function test_permissions_without_company(): void {
        $this->resetAfterTest();
        $context = \context_system::instance();
        $this->setUser($this->getDataGenerator()->create_user());

        $this->assertFalse(template::can_manage_context($context));
        $this->assertFalse(template::can_read_context($context));
        $this->assertFalse(competency_framework::can_manage_context($context));
        competency_framework::can_read_context($context);
    }
}
