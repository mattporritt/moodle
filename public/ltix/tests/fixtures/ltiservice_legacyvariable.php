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

namespace ltiservice_legacyvariable\local\service;

/**
 * A fixture service of the old ltiservice plugin type, which resolves a variable the old way, in parse_value().
 *
 * @package    core_ltix
 * @copyright  2027 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class legacyvariable extends \core_ltix\local\ltiservice\service_base {
    /**
     * Class constructor.
     */
    public function __construct() {
        parent::__construct();
        $this->id = 'legacyvariable';
        $this->name = 'Legacy variable fixture';
    }

    /**
     * Get the resources for this service.
     *
     * @return array
     */
    public function get_resources() {
        return [];
    }

    #[\Override]
    public function parse_value($value) {
        return str_replace('$Legacyfixture.variable', 'legacy value', $value);
    }
}
