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

use restore_path_element;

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
     * Each legacy path shares the processing object of the current path it mirrors, so the restore plugin objects that
     * the step already created are reused, and the after_execute and after_restore methods of the plugins run once.
     * Add the paths to a step with its prepare_pathelements(), after the plugin structures of the core plugin types.
     *
     * @param restore_path_element[] $current The paths of the current structure, including those of the plugins.
     * @param restore_path_element $element The element of the activity that the plugins attach to.
     * @return restore_path_element[] The legacy paths.
     */
    public static function get_paths(array $current, restore_path_element $element): array {
        $parentpath = $element->get_path();
        $parent = basename($parentpath);
        $pattern = '~^' . preg_quote($parentpath, '~') . '/plugin_(' . implode('|', self::PLUGIN_TYPES) .
            ')_([a-z0-9]+)_' . preg_quote($parent, '~') . '(/.*)?$~';
        $oldtypes = array_flip(self::PLUGIN_TYPES);
        $paths = [];
        foreach ($current as $path) {
            if (!preg_match($pattern, $path->get_path(), $matches)) {
                continue;
            }
            $legacy = new restore_path_element(
                $path->get_name(),
                self::get_legacy_path($path->get_path(), $oldtypes[$matches[1]], $matches[1], $matches[2], $parentpath),
            );
            $legacy->set_processing_object($path->get_processing_object());
            $paths[] = $legacy;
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
