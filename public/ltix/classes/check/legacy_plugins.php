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

namespace core_ltix\check;

use core\check\check;
use core\check\result;
use core_component;

/**
 * Warns about installed plugins of the deprecated LTI plugin types, which will stop working in a later release.
 *
 * @package    core_ltix
 * @category   check
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class legacy_plugins extends check {
    /** @var string[] The deprecated plugin types, each with the core_ltix type that replaces it. */
    private const TYPES = [
        'ltisource' => 'ltixsource',
    ];

    #[\Override]
    public function get_name(): string {
        return get_string('checklegacyplugins', 'core_ltix');
    }

    #[\Override]
    public function get_action_link(): ?\action_link {
        return new \action_link(
            new \moodle_url('/admin/plugins.php'),
            get_string('pluginsoverview', 'core_admin')
        );
    }

    #[\Override]
    public function get_result(): result {
        $components = [];
        foreach (self::TYPES as $oldtype => $newtype) {
            foreach (array_keys(core_component::get_plugin_list($oldtype)) as $name) {
                $components[] = $oldtype . '_' . $name;
            }
        }

        if (empty($components)) {
            return new result(result::OK, get_string('checklegacyplugins_ok', 'core_ltix'));
        }

        $details = \html_writer::tag('p', get_string('checklegacyplugins_details', 'core_ltix'));
        $details .= \html_writer::alist(array_map(fn($component) => s($component), $components));
        return new result(result::WARNING, get_string(
            count($components) == 1 ? 'checklegacyplugins_warning' : 'checklegacyplugins_warning_plural',
            'core_ltix',
            count($components)
        ), $details);
    }
}
