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

namespace mod_lti\local\backup;

use core_component;
use restore_path_element;
use restore_structure_step;

/**
 * Restores the LTI service and source data of backups made before core_ltix.
 *
 * Those backups (Moodle 5.3 and earlier) hold the data of each plugin under a subplugin element of the activity,
 * such as subplugin_ltiservice_gradebookservices_lti. The plugins are now core plugin types, ltixservice and
 * ltixsource, whose elements are named plugin_ltixservice_gradebookservices_lti. For each installed plugin of the new
 * types, this accepts the old element as well, and passes it to the restore code of the plugin of the same name.
 * Data of a plugin that has no counterpart in the new types is not restored.
 *
 * @package    mod_lti
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class legacy_restore {
    /** @var string[] The old subplugin types, and the plugin types that replace them. */
    public const PLUGIN_TYPES = [
        'ltiservice' => 'ltixservice',
        'ltisource' => 'ltixsource',
    ];

    /**
     * Get the restore paths that accept the legacy elements of the plugins of the core plugin types.
     *
     * The paths use the process_* methods of the restore plugin classes, so the plugins need no change. Add them to a
     * step with its prepare_pathelements(), after the paths of the current structure.
     *
     * @param restore_structure_step $step The step that restores the activity.
     * @param restore_path_element $element The element of the activity that the plugins attach to.
     * @return restore_path_element[] The legacy paths.
     */
    public static function get_paths(restore_structure_step $step, restore_path_element $element): array {
        $paths = [];
        foreach (self::PLUGIN_TYPES as $oldtype => $newtype) {
            foreach (core_component::get_plugin_list($newtype) as $name => $dir) {
                $classname = "restore_{$newtype}_{$name}_plugin";
                $file = "{$dir}/backup/moodle2/{$classname}.class.php";
                if (!file_exists($file)) {
                    continue;
                }
                require_once($file);
                $plugin = new $classname($newtype, $name, $step);
                foreach ($plugin->define_plugin_structure($element) as $path) {
                    $legacy = new restore_path_element(
                        $path->get_name(),
                        self::get_legacy_path($path->get_path(), $oldtype, $newtype, $name, $element->get_path()),
                    );
                    $legacy->set_processing_object($path->get_processing_object());
                    $paths[] = $legacy;
                }
            }
        }
        return $paths;
    }

    /**
     * Get the legacy form of the path of a plugin element.
     *
     * @param string $path The path of the element, under the plugin element of the core plugin type.
     * @param string $oldtype The old subplugin type, such as ltiservice.
     * @param string $newtype The core plugin type, such as ltixservice.
     * @param string $name The name of the plugin.
     * @param string $parentpath The path of the element the plugin is attached to, such as /activity/lti.
     * @return string The path under the subplugin element of the old type.
     */
    public static function get_legacy_path(
        string $path,
        string $oldtype,
        string $newtype,
        string $name,
        string $parentpath
    ): string {
        $parent = basename($parentpath);
        $from = "{$parentpath}/plugin_{$newtype}_{$name}_{$parent}";
        $to = "{$parentpath}/subplugin_{$oldtype}_{$name}_{$parent}";
        return $to . substr($path, strlen($from));
    }
}
