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

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../lib/behat/behat_base.php');

/**
 * Behat steps for core_ltix.
 *
 * @package    core_ltix
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_core_ltix extends behat_base {
    /**
     * Visit the manage tools page with the cartridgeurl parameter set to a file on this site.
     *
     * @When /^I visit the LTI manage tools page with the cartridge URL "([^"]*)"$/
     * @param string $path path of the cartridge file relative to the site root, starting with a slash
     */
    public function i_visit_the_manage_tools_page_with_the_cartridge_url(string $path): void {
        global $CFG;

        $url = new \moodle_url('/ltix/toolconfigure.php', ['cartridgeurl' => $CFG->wwwroot . $path]);
        $this->execute('behat_general::i_visit', [$url]);
    }
}
