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

namespace ltiservice_legacyinstance\local\service;

/**
 * A fixture service which only overrides the deprecated instance methods.
 *
 * @package    core_ltix
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class legacyinstance extends \core_ltix\local\ltiservice\service_base {
    /** @var string[] The calls received, as "method:lti name". */
    public static array $calls = [];

    /**
     * Class constructor.
     */
    public function __construct() {
        parent::__construct();
        $this->id = 'legacyinstance';
        $this->name = 'Legacy instance fixture';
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
    public function instance_added(object $lti): void {
        self::$calls[] = "instance_added:{$lti->name}";
    }

    #[\Override]
    public function instance_updated(object $lti): void {
        self::$calls[] = "instance_updated:{$lti->name}";
    }
}
