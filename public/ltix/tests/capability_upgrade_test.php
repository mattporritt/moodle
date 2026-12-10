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

namespace core_ltix;

/**
 * Tests that the permissions of the mod/lti tool capabilities are copied to the moodle/ltix capabilities on upgrade.
 *
 * @package    core_ltix
 * @category   test
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class capability_upgrade_test extends \advanced_testcase {
    /** @var string[] The new capability for each old capability it copies its permissions from. */
    private const CAPABILITIES = [
        'mod/lti:manage' => 'moodle/ltix:manage',
        'mod/lti:admin' => 'moodle/ltix:admin',
        'mod/lti:addcoursetool' => 'moodle/ltix:addcoursetool',
        'mod/lti:requesttooladd' => 'moodle/ltix:requesttooladd',
        'mod/lti:addpreconfiguredinstance' => 'moodle/ltix:viewcoursetools',
    ];

    /**
     * Set the permission of an old capability. Writes the record directly, as assign_capability() reports deprecated capabilities.
     *
     * @param string $capability The old capability.
     * @param int $permission The permission.
     * @param int $roleid The role id.
     * @param int $contextid The context id.
     */
    private function set_old_permission(string $capability, int $permission, int $roleid, int $contextid): void {
        global $DB;

        $DB->delete_records('role_capabilities', ['capability' => $capability, 'roleid' => $roleid, 'contextid' => $contextid]);
        $DB->insert_record('role_capabilities', (object) [
            'contextid' => $contextid,
            'roleid' => $roleid,
            'capability' => $capability,
            'permission' => $permission,
            'timemodified' => time(),
            'modifierid' => 0,
        ]);
    }

    /**
     * Add the old capabilities with their default permissions, as they are on a site upgraded from 5.3.
     *
     * They are deprecated, so a fresh install does not have them.
     */
    private function add_old_capabilities(): void {
        global $DB;

        $definitions = [
            'mod/lti:manage' => [CONTEXT_MODULE, RISK_PERSONAL, ['teacher', 'editingteacher', 'manager']],
            'mod/lti:admin' => [CONTEXT_MODULE, RISK_PERSONAL, []],
            'mod/lti:addcoursetool' => [CONTEXT_COURSE, 0, ['editingteacher', 'manager']],
            'mod/lti:requesttooladd' => [CONTEXT_COURSE, 0, ['editingteacher', 'manager']],
        ];
        foreach ($definitions as $name => [$contextlevel, $risk, $archetypes]) {
            $DB->insert_record('capabilities', (object) [
                'name' => $name,
                'captype' => 'write',
                'contextlevel' => $contextlevel,
                'component' => 'mod_lti',
                'riskbitmask' => $risk,
            ]);
            foreach ($archetypes as $archetype) {
                foreach (get_archetype_roles($archetype) as $role) {
                    $this->set_old_permission($name, CAP_ALLOW, $role->id, \context_system::instance()->id);
                }
            }
        }
        \core_cache\cache::make('core', 'capabilities')->delete('core_capabilities');
    }

    /**
     * Customise the permissions of the old capabilities in the site, category and course contexts.
     *
     * @return \stdClass The course, category and role ids.
     */
    private function customise_old_permissions(): \stdClass {
        global $DB;

        $category = $this->getDataGenerator()->create_category();
        $course = $this->getDataGenerator()->create_course(['category' => $category->id]);
        $teacherid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        $studentid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        $system = \context_system::instance();
        $categorycontext = \context_coursecat::instance($category->id);
        $coursecontext = \context_course::instance($course->id);

        $this->set_old_permission('mod/lti:addcoursetool', CAP_ALLOW, $studentid, $system->id);
        assign_capability('mod/lti:addpreconfiguredinstance', CAP_PROHIBIT, $teacherid, $system->id, true);
        $this->set_old_permission('mod/lti:manage', CAP_PREVENT, $teacherid, $categorycontext->id);
        $this->set_old_permission('mod/lti:requesttooladd', CAP_PREVENT, $studentid, $coursecontext->id);
        $this->set_old_permission('mod/lti:admin', CAP_ALLOW, $studentid, $coursecontext->id);

        return (object) ['course' => $course, 'category' => $category, 'teacherid' => $teacherid, 'studentid' => $studentid];
    }

    /**
     * Remove the new capabilities, as they are before the upgrade.
     */
    private function remove_new_capabilities(): void {
        global $DB;

        foreach (self::CAPABILITIES as $new) {
            $DB->delete_records('role_capabilities', ['capability' => $new]);
            $DB->delete_records('capabilities', ['name' => $new]);
        }
        \core_cache\cache::make('core', 'capabilities')->delete('core_capabilities');
    }

    /**
     * Get the permissions of a capability, keyed by role and context.
     *
     * @param string $capability The capability.
     * @return int[] The permissions.
     */
    private function get_permissions(string $capability): array {
        global $DB;

        $permissions = [];
        foreach ($DB->get_records('role_capabilities', ['capability' => $capability]) as $record) {
            $permissions["{$record->roleid}-{$record->contextid}"] = (int) $record->permission;
        }
        ksort($permissions);
        return $permissions;
    }

    /**
     * Customised permissions are copied to the new capabilities and the old ones are unchanged.
     */
    public function test_permissions_are_copied_to_the_new_capabilities(): void {
        $this->resetAfterTest();
        $this->add_old_capabilities();
        $data = $this->customise_old_permissions();
        $before = array_map([$this, 'get_permissions'], array_keys(self::CAPABILITIES));
        $this->remove_new_capabilities();

        update_capabilities('moodle');

        $index = 0;
        foreach (self::CAPABILITIES as $old => $new) {
            $this->assertNotEmpty($before[$index]);
            $this->assertSame($before[$index], $this->get_permissions($new), "Permissions copied from {$old} to {$new}");
            $this->assertSame($before[$index], $this->get_permissions($old), "Permissions of {$old} are unchanged");
            $index++;
        }

        // The customised permissions are in the site, category and course contexts.
        $system = \context_system::instance();
        $categorycontext = \context_coursecat::instance($data->category->id);
        $coursecontext = \context_course::instance($data->course->id);
        $permissions = $this->get_permissions('moodle/ltix:addcoursetool');
        $this->assertSame(CAP_ALLOW, $permissions["{$data->studentid}-{$system->id}"]);
        $this->assertSame(CAP_PROHIBIT, $this->get_permissions('moodle/ltix:viewcoursetools')["{$data->teacherid}-{$system->id}"]);
        $this->assertSame(CAP_PREVENT, $this->get_permissions('moodle/ltix:manage')["{$data->teacherid}-{$categorycontext->id}"]);
        $this->assertSame(
            CAP_PREVENT,
            $this->get_permissions('moodle/ltix:requesttooladd')["{$data->studentid}-{$coursecontext->id}"]
        );
        $this->assertSame(CAP_ALLOW, $this->get_permissions('moodle/ltix:admin')["{$data->studentid}-{$coursecontext->id}"]);
    }

    /**
     * Updating the capabilities again changes nothing.
     */
    public function test_repeating_the_update_changes_nothing(): void {
        $this->resetAfterTest();
        $this->add_old_capabilities();
        $this->customise_old_permissions();
        $this->remove_new_capabilities();

        update_capabilities('moodle');
        $first = array_map([$this, 'get_permissions'], self::CAPABILITIES);
        update_capabilities('moodle');

        $this->assertSame($first, array_map([$this, 'get_permissions'], self::CAPABILITIES));
    }

    /**
     * Without old capabilities to copy from, as on a new site, the new capabilities get their default permissions.
     */
    public function test_new_site_gets_the_default_permissions(): void {
        global $DB;
        $this->resetAfterTest();
        $this->remove_new_capabilities();

        update_capabilities('moodle');

        $system = \context_system::instance();
        $teacherid = $DB->get_field('role', 'id', ['shortname' => 'editingteacher'], MUST_EXIST);
        $studentid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        foreach (['addcoursetool', 'manage', 'requesttooladd', 'viewcoursetools'] as $name) {
            $permissions = $this->get_permissions("moodle/ltix:{$name}");
            $this->assertSame(CAP_ALLOW, $permissions["{$teacherid}-{$system->id}"], $name);
            $this->assertArrayNotHasKey("{$studentid}-{$system->id}", $permissions, $name);
        }
        $this->assertSame([], $this->get_permissions('moodle/ltix:admin'));
    }
}
