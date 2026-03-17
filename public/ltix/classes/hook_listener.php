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

use core\hook\di_configuration;
use core_course\hook\before_course_deleted;
use core_ltix\local\lticore\message\type\message_type_definition;
use core_ltix\local\lticore\message\type\message_type_registry;
use core_ltix\local\ltiservice\plugin_substitution_service;
use core_ltix\local\ltiservice\plugin_substitution_service_interface;
use core_ltix\local\ltiservice\service_plugin_registry;
use core_ltix\local\placement\placement_repository;

/**
 * Hook listener for core_ltix.
 *
 * @package    core_ltix
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_listener {
    /**
     * Register the core_ltix definitions in the dependency injection container.
     *
     * @param di_configuration $hook
     */
    public static function inject_dependencies(di_configuration $hook): void {
        $hook->add_definition(
            id: plugin_substitution_service_interface::class,
            definition: function (service_plugin_registry $pluginregistry): plugin_substitution_service_interface {
                return new plugin_substitution_service($pluginregistry);
            },
        );
        $hook->add_definition(
            id: message_type_registry::class,
            definition: function (): message_type_registry {
                return new message_type_registry([
                    new message_type_definition(
                        'LtiResourceLinkRequest', // Canonical value is v1p3.
                        [
                            'basic-lti-launch-request', // Version 1.1/2.0.
                        ],
                    ),
                    new message_type_definition(
                        'LtiDeepLinkingRequest', // Canonical value is v1p3.
                        [
                            'ContentItemSelectionRequest', // Version 1.1/2.0.
                        ],
                    ),
                ]);
            },
        );
    }

    /**
     * Delete the placement status overrides of a course which is being deleted.
     *
     * @param before_course_deleted $hook
     */
    public static function delete_course_placement_statuses(before_course_deleted $hook): void {
        placement_repository::delete_placement_statuses_in_context(\core\context\course::instance($hook->course->id)->id);
    }
}
