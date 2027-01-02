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

namespace core_ltix\tests;

/**
 * Installs fixture plugins of the old ltiservice type for a test, and clears the notices already raised.
 *
 * @package    core_ltix
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait legacy_service_plugins_trait {
    /** @var array|null The plugin list of core_component before the fixtures were added. */
    private ?array $originalplugins = null;

    /**
     * Add ltiservice plugins to the plugin list of core_component, and forget the notices raised so far.
     *
     * The plugin list is put back, and the notices forgotten, when the test ends.
     *
     * @param string[] $names The names of the plugins, `legacyfixture`, `legacyinstance`, `legacyvariable`
     *                        or `profile`.
     */
    protected function install_legacy_service_plugins(array $names): void {
        global $CFG;
        $plugins = new \ReflectionProperty(\core_component::class, 'plugins');
        $this->originalplugins ??= $plugins->getValue();
        $list = $this->originalplugins;
        foreach ($names as $name) {
            require_once($CFG->dirroot . "/ltix/tests/fixtures/ltiservice_{$name}.php");
            $list['ltiservice'][$name] = $CFG->dirroot . "/ltix/tests/fixtures/ltiservice_{$name}";
        }
        $plugins->setValue(null, $list);
        $this->reset_legacy_service_notices();
    }

    /**
     * Forget the notices about ltiservice plugins that were raised, so that they are raised again.
     */
    protected function reset_legacy_service_notices(): void {
        (new \ReflectionProperty(\core_ltix\helper::class, 'legacyservicenotices'))->setValue(null, []);
    }

    /**
     * Put the plugin list and the notices back as they were.
     */
    protected function restore_legacy_service_plugins(): void {
        if ($this->originalplugins !== null) {
            (new \ReflectionProperty(\core_component::class, 'plugins'))->setValue(null, $this->originalplugins);
            $this->originalplugins = null;
        }
        $this->reset_legacy_service_notices();
    }
}
