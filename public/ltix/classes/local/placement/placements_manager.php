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

namespace core_ltix\local\placement;

/**
 * LTI Placements manager.
 *
 * @package    core_ltix
 * @copyright  2025 Jake Dallimore <jrhdallimore@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class placements_manager {
    /** @var placements_manager|null $instance the singleton instance. */
    private static ?placements_manager $instance = null;

    /** @var array $placementtypehandlers list of all registered handlers, indexed by placementtype string. */
    private array $placementtypehandlers = [];

    /**
     * Factory method returning the singleton.
     *
     * @return placements_manager the instance.
     */
    public static function get_instance(): self {
        if (!isset(self::$instance)) {
            self::$instance = new self();
            self::$instance->init_placement_type_handlers();
        }
        return self::$instance;
    }

    /**
     * Updates the lti_placement_type table with the component placement type definitions.
     * If no parameters are given, the function updates the core moodle placement types only.
     *
     * Note that the absence of the db/lti.php, placement type definition file
     * will cause any stored placement types for the component to be removed from
     * the database.
     *
     * This function IS safe to call during upgrade, such as if a component needs to load placementtypes before using them in an
     * upgrade step.
     *
     * @param string $component the frankenstyle component name.
     * @return void
     */
    public static function update_placement_types(string $component = 'core'): void {
        global $DB;

        // Core install and upgrade use 'moodle', but placement types are always registered against 'core'.
        if ($component === 'moodle') {
            $component = 'core';
        }

        $fileplacementtypes = self::load_placement_types($component);
        $fileplacementtypesnames = array_keys($fileplacementtypes);

        $registeredplacementtypes = $DB->get_records_menu('lti_placement_type', ['component' => $component], '', 'id, type');

        $newplacementtypes = array_diff($fileplacementtypesnames, $registeredplacementtypes);
        foreach ($newplacementtypes as $newplacementtype) {
            $DB->insert_record('lti_placement_type', ['component' => $component, 'type' => $newplacementtype]);
        }

        $deletedplacementtypes = array_diff($registeredplacementtypes, $fileplacementtypesnames);
        self::placement_types_cleanup($deletedplacementtypes);

        self::reset_handlers();
    }

    /**
     * Removes all of a component's placement types, along with any placements using them.
     *
     * This is used when the component is uninstalled, so it does not rely on the component's files being present.
     *
     * @param string $component the frankenstyle component name.
     * @return void
     */
    public static function delete_placement_types(string $component): void {
        global $DB;

        // Core upgrade steps uninstall plugins, and can do so before the placement tables have been created.
        if (!$DB->get_manager()->table_exists('lti_placement_type')) {
            return;
        }

        $placementtypes = $DB->get_records_menu('lti_placement_type', ['component' => $component], '', 'id, type');
        self::placement_types_cleanup($placementtypes);

        self::reset_handlers();
    }

    /**
     * Get an instance of a component's deeplinking placement handler.
     *
     * @param string $placementtype the placement type string. e.g. 'mod_lti:activityplacement'.
     * @return deeplinking_placement_handler
     */
    public function get_deeplinking_placement_instance(string $placementtype): deeplinking_placement_handler {
        $componentclassname = self::handler_from_placement_type($placementtype);

        if (is_null($componentclassname)) {
            throw new \coding_exception("No handler found for placement type '$placementtype'");
        }
        $componentclassname = "\\" . $componentclassname;

        if (!is_subclass_of($componentclassname, deeplinking_placement_handler::class)) {
            throw new \coding_exception("Handler must implement " . deeplinking_placement_handler::class);
        }

        return $componentclassname::instance();
    }

    /**
     * Loads the lti placement types from disk for the given component.
     *
     * @param string $component the frankenstyle component name.
     * @return array the array of placement types.
     */
    private static function load_placement_types(string $component): array {
        $componentparts = \core_component::normalize_component($component);
        if (\core_component::is_plugintype_in_deprecation($componentparts[0])) {
            debugging("Skipping LTI placement type loading for component '$component'. This component is in deprecation.");
            return [];
        }

        $filepath = \core\component::get_component_directory($component) . '/db/lti.php';

        $placementtypes = [];
        if (file_exists($filepath)) {
            require($filepath);
        }

        return array_filter($placementtypes, function ($placementtypeinfo, $placementtype) use ($component) {
            $validformat = self::is_valid_placement_type_string($placementtype);
            if (!$validformat) {
                debugging("Invalid placement type name '$placementtype'. Should be of the format: " .
                    "'frankenstyle_component:placementname'. Loading of this placement type has been skipped.");
                return false;
            }

            if (self::get_component_string_from_placement_type($placementtype) != $component) {
                debugging("Invalid placement type name '$placementtype' for component '$component'. The component prefix must " .
                    "match the component providing the placement. Loading of this placement type has been skipped.");
                return false;
            }

            return true;
        }, ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Delete placement types, along with their placements and the config and status of those placements.
     *
     * @param array $placementtypes array of placement types to delete, indexed by record id.
     * @return void
     */
    private static function placement_types_cleanup(array $placementtypes): void {
        global $DB;
        if (empty($placementtypes)) {
            return;
        }

        // Note: while lti_resource_link records have an association with placements, they are usable without the placement that
        // created them. As such, they will not be removed here as part of a placement type removal.

        [$insql, $inparams] = $DB->get_in_or_equal(array_keys($placementtypes), SQL_PARAMS_NAMED);
        $placementssql = "SELECT id FROM {lti_placement} WHERE placementtypeid $insql";
        $DB->delete_records_select('lti_placement_config', "placementid IN ($placementssql)", $inparams);
        $DB->delete_records_select('lti_placement_status', "placementid IN ($placementssql)", $inparams);
        $DB->delete_records_select('lti_placement', "placementtypeid $insql", $inparams);
        $DB->delete_records_list('lti_placement_type', 'id', array_keys($placementtypes));
    }

    /**
     * Discard the cached placement type handlers, so that they are reloaded from disk on next use.
     *
     * @return void
     */
    private static function reset_handlers(): void {
        self::$instance = null;
        \cache::make('core', 'ltix_placementtype_handlers')->delete('handlers');
    }

    /**
     * Just return the first token in the placement type string.
     *
     * No validation done here, so make sure to call something like {@see self::is_valid_placement_type()} for that.
     *
     * @param string $placementtype the placement type string.
     * @return string the component portion of the string.
     */
    private static function get_component_string_from_placement_type(string $placementtype): string {
        return explode(':', $placementtype)[0];
    }

    /**
     * Validate a placement type string follows the COMPONENTNAME:PLACEMENTNAME syntax and contains a valid component.
     *
     * @param string $placementtype the placement type string.
     * @return bool true if valid, false otherwise.
     */
    private static function is_valid_placement_type_string(string $placementtype): bool {
        if (!preg_match('/^[a-z0-9_]+:[a-z0-9_]+$/', $placementtype)) {
            return false;
        }

        return in_array(
            self::get_component_string_from_placement_type($placementtype),
            \core_component::get_component_names(includecore: true)
        );
    }

    /**
     * Validate both the format of a given placement type and its implementation (existence) in the system.
     *
     * @param string $placementtype The placement type string.
     * @return bool true if valid, false otherwise.
     */
    public static function is_valid_placement_type(string $placementtype): bool {
        global $DB;

        return self::is_valid_placement_type_string($placementtype) &&
            $DB->record_exists('lti_placement_type', ['type' => $placementtype]);
    }

    /**
     * Init placement type handlers instance var from cache, or from disk if the cache isn't built yet.
     *
     * @return void
     */
    private function init_placement_type_handlers(): void {
        if (!$this->load_placement_type_handlers_from_cache()) {
            $this->load_placement_type_handlers_from_disk();
        }
    }

    /**
     * Load placement type handlers from cache, updating instance vars in the process.
     *
     * @return bool true if successfully loaded from cache, false otherwise.
     */
    private function load_placement_type_handlers_from_cache(): bool {
        if (!CACHE_DISABLE_ALL) {
            $cache = \cache::make('core', 'ltix_placementtype_handlers');
            $handlers = $cache->get('handlers');

            if (is_array($handlers)) {
                $this->placementtypehandlers = $handlers;
                return true;
            }
        }
        return false;
    }

    /**
     * Load placement type handlers from disk, updating instance vars and caching in the process.
     *
     * @return void
     */
    private function load_placement_type_handlers_from_disk(): void {
        $componentnames = ['core'];
        foreach (\core\component::get_plugin_types() as $plugintype => $plugintypedir) {
            foreach (\core\component::get_plugin_list($plugintype) as $pluginname => $plugindir) {
                if ($plugindir) {
                    $componentnames[] = "{$plugintype}_{$pluginname}";
                }
            }
        }

        foreach ($componentnames as $component) {
            $componentplacements = self::load_placement_types($component);

            if (!is_array($componentplacements) || !$componentplacements) {
                continue;
            }

            foreach ($componentplacements as $placementtype => $placementtypeinfo) {
                // Note: a component may not specify a handler for a given placement type. It depends on usage of the type.
                if (!array_key_exists('handler', $placementtypeinfo)) {
                    continue;
                }

                $this->placementtypehandlers[$placementtype] = [
                    'handler' => ltrim($placementtypeinfo['handler'], '\\'), // Normalise leading slashes.
                    'component' => $component,
                ];
            }
        }
        $cache = \cache::make('core', 'ltix_placementtype_handlers');
        $cache->set('handlers', $this->placementtypehandlers);
    }

    /**
     * Helper to get a fully qualified class from a placement type string.
     *
     * @param string $placementtype the placement type, in the format COMPONENT:PLACEMENTNAME. e.g. 'mod_lti:activityplacement'.
     * @return null|string the fully qualified classname of the component's placement class for the given placement type, else null.
     * @throws \coding_exception if an invalid placement type is given.
     */
    private function handler_from_placement_type(string $placementtype): ?string {
        if (!self::is_valid_placement_type_string($placementtype)) {
            throw new \coding_exception("Invalid placement type. Should be of the form 'component:placementtypename'.");
        }

        // Note: not all placement type definitions require handlers.
        // Null is a valid return, used when the type is valid, but no handler was found.
        return $this->placementtypehandlers[$placementtype]['handler'] ?? null;
    }
}
