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

/**
 * Define behat generator for core_ltix.
 *
 * @package    core_ltix
 * @category   test
 * @copyright  2025 Jake Dallimore <jrhdallimore@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_core_ltix_generator extends behat_generator_base {
    /**
     * Get list of entities for core_ltix behat tests.
     *
     * @return array[] List of entity definitions.
     */
    protected function get_creatable_entities(): array {
        return [
            'tool placements' => [
                'singular' => 'tool placement',
                'datagenerator' => 'tool_placements',
                'required' => ['placementtype', 'tool'],
                'switchids' => ['tool' => 'toolid', 'placementtype' => 'placementtypeid'],
            ],
        ];
    }

    /**
     * Handles the switchid ['tool' => 'toolid'] for finding a tool by name.
     *
     * @param string $name the name of the tool.
     * @return int the id of the tool type identified by the name $name.
     */
    protected function get_tool_id(string $name): int {
        global $DB;

        if (!$id = $DB->get_field('lti_types', 'id', ['name' => $name])) {
            throw new coding_exception('The specified tool with name "' . $name . '" does not exist');
        }
        return (int) $id;
    }

    /**
     * Handles the switchid ['placementtype' => 'placementtypeid'] for finding a placement type by name.
     *
     * @param string $type the type string of the placement type.
     * @return int the id of the placement type identified by the type $name.
     */
    protected function get_placementtype_id(string $type): int {
        global $DB;

        if (!$id = $DB->get_field('lti_placement_type', 'id', ['type' => $type])) {
            throw new coding_exception('The specified placement type with type "' . $type . '" does not exist');
        }
        return (int) $id;
    }
}
