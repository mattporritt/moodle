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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace core_ltix\local;

use core_component;

/**
 * Reads third-party plugins of an old mod_lti subplugin type next to the core_ltix plugin type that replaces it.
 *
 * Used for the ltisource and ltiservice types, which are replaced by ltixsource and ltixservice. Plugins of the new type
 * come first. A plugin of the old type is used for one deprecation period, with a debugging notice naming it.
 *
 * The notice is a DEBUG_DEVELOPER debugging() call. On a site with debug display on, it is shown as an error, so a
 * front-channel endpoint that does not define NO_DEBUG_DISPLAY (for example mod/lti/auth.php) fails. Turn debug display
 * off, or uninstall the old plugin, to avoid this. Production sites do not show DEBUG_DEVELOPER messages.
 *
 * @package    core_ltix
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class legacy_plugin_helper {
    /** @var string[] Components already reported in this request. */
    private static array $notified = [];

    /**
     * Get the plugins to use for a plugin type, new type first, then plugins of the old type.
     *
     * A plugin of the old type with the same name as a plugin of the new type is skipped.
     *
     * @param string $newtype The core_ltix plugin type, for example ltixsource.
     * @param string $oldtype The old mod_lti subplugin type, for example ltisource.
     * @return string[] Component names, for example ltixsource_foo and ltisource_bar.
     */
    public static function get_plugins(string $newtype, string $oldtype): array {
        $components = [];
        $newnames = array_keys(core_component::get_plugin_list($newtype));
        foreach ($newnames as $name) {
            $components[] = "{$newtype}_{$name}";
        }

        foreach (array_keys(core_component::get_plugin_list($oldtype)) as $name) {
            $duplicate = in_array($name, $newnames);
            self::notify($newtype, $oldtype, $name, $duplicate);
            if (!$duplicate) {
                $components[] = "{$oldtype}_{$name}";
            }
        }

        return $components;
    }

    /**
     * Report a plugin of an old type, once per plugin in each request.
     *
     * @param string $newtype The core_ltix plugin type.
     * @param string $oldtype The old mod_lti subplugin type.
     * @param string $name The plugin name.
     * @param bool $duplicate Whether a plugin of the new type with the same name exists, so this one is not used.
     */
    private static function notify(string $newtype, string $oldtype, string $name, bool $duplicate): void {
        $component = "{$oldtype}_{$name}";
        if (isset(self::$notified[$component])) {
            return;
        }
        self::$notified[$component] = true;

        $a = (object) ['plugin' => $component, 'newtype' => $newtype];
        $identifier = $duplicate ? 'legacypluginduplicate' : 'legacyplugin';
        debugging(get_string($identifier, 'core_ltix', $a), DEBUG_DEVELOPER);
    }

    /**
     * Forget the components already reported, so unit tests can check the notices again.
     */
    public static function reset_notified(): void {
        self::$notified = [];
    }
}
