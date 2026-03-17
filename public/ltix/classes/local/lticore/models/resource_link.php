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

namespace core_ltix\local\lticore\models;

use core\persistent;
use core_text;
use lang_string;

/**
 * Resource link persistent.
 *
 * @package    core_ltix
 * @copyright  2024 Jake Dallimore <jrhdallimore@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class resource_link extends persistent {
    /** @var string The table name. */
    public const TABLE = 'lti_resource_link';

    /**
     * Define the properties of a resource link.
     *
     * @return array The persistent property definitions, keyed by property name.
     */
    protected static function define_properties(): array {
        return [
            'typeid' => [
                'type' => PARAM_INT,
            ],
            'component' => [
                'type' => PARAM_COMPONENT,
            ],
            'itemtype' => [
                // Validated by validate_itemtype().
                'type' => PARAM_RAW,
            ],
            'itemid' => [
                'type' => PARAM_INT,
            ],
            'contextid' => [
                'type' => PARAM_INT,
            ],
            'url' => [
                'type' => PARAM_URL,
            ],
            'title' => [
                'type' => PARAM_TEXT,
            ],
            'text' => [
                // Stored as provided, and cleaned on output by format_text() according to textformat.
                'type' => PARAM_RAW,
                'default' => null,
                'null' => NULL_ALLOWED,
            ],
            'textformat' => [
                'type' => PARAM_INT,
                'default' => FORMAT_MOODLE,
                'null' => NULL_NOT_ALLOWED,
                'choices' => [
                    FORMAT_MOODLE,
                    FORMAT_HTML,
                    FORMAT_PLAIN,
                    FORMAT_MARKDOWN,
                ],
            ],
            'gradable' => [
                'type' => PARAM_BOOL,
                'default' => false,
            ],
            'launchcontainer' => [
                'type' => PARAM_INT,
                'default' => \core_ltix\constants::LTI_LAUNCH_CONTAINER_DEFAULT,
                'null' => NULL_NOT_ALLOWED,
                'choices' => [
                    \core_ltix\constants::LTI_LAUNCH_CONTAINER_DEFAULT,
                    \core_ltix\constants::LTI_LAUNCH_CONTAINER_EMBED,
                    \core_ltix\constants::LTI_LAUNCH_CONTAINER_EMBED_NO_BLOCKS,
                    \core_ltix\constants::LTI_LAUNCH_CONTAINER_WINDOW,
                    \core_ltix\constants::LTI_LAUNCH_CONTAINER_REPLACE_MOODLE_WINDOW,
                ],
            ],
            'customparams' => [
                // Raw key=value lines, as in mod_lti. Values such as 'a=1<2' must survive intact.
                'type' => PARAM_RAW,
                'default' => null,
                'null' => NULL_ALLOWED,
            ],
            'icon' => [
                'type' => PARAM_URL,
                'default' => null,
                'null' => NULL_ALLOWED,
            ],
            'servicesalt' => [
                'type' => PARAM_TEXT,
                'default' => null,
                'null' => NULL_ALLOWED,
            ],
        ];
    }

    /**
     * Whether the link accepts grades from the tool.
     *
     * @return bool
     */
    public function is_gradable(): bool {
        return $this->get('gradable');
    }

    /**
     * Validate the itemtype.
     *
     * Item types are identifiers, such as 'mod_lti:activityplacement', stored in a char(100) column.
     *
     * @param string $value The itemtype.
     * @return true|lang_string True if valid, else a lang_string describing the problem.
     */
    protected function validate_itemtype(string $value) {
        if (core_text::strlen($value) > 100) {
            return new lang_string('maximumchars', 'moodle', 100);
        }
        if (!preg_match('/^[A-Za-z0-9_.:\-]+$/', $value)) {
            return new lang_string('invaliddata', 'error');
        }
        return true;
    }

    /**
     * Validate the title length, which is stored in a char(255) column.
     *
     * @param string $value The title.
     * @return true|lang_string True if valid, else a lang_string describing the problem.
     */
    protected function validate_title(string $value) {
        if (core_text::strlen($value) > 255) {
            return new lang_string('maximumchars', 'moodle', 255);
        }
        return true;
    }

    /**
     * Validate the services salt length, which is stored in a char(40) column.
     *
     * @param string|null $value The services salt.
     * @return true|lang_string True if valid, else a lang_string describing the problem.
     */
    protected function validate_servicesalt(?string $value) {
        if ($value !== null && core_text::strlen($value) > 40) {
            return new lang_string('maximumchars', 'moodle', 40);
        }
        return true;
    }
}
