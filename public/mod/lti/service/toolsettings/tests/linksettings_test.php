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

namespace ltiservice_toolsettings;

use ltiservice_toolsettings\local\resources\linksettings;
use ltiservice_toolsettings\local\service\toolsettings;

/**
 * Unit tests for the tool settings link settings resource.
 *
 * @package    ltiservice_toolsettings
 * @category   test
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(linksettings::class)]
final class linksettings_test extends \advanced_testcase {
    /**
     * Test that a request for a link id that does not exist returns a 404.
     *
     * @param string $method The HTTP request method.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unknown_link_provider')]
    public function test_execute_unknown_link(string $method): void {
        $this->resetAfterTest();

        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['PATH_INFO'] = '/links/999999/custom';

        $response = new \mod_lti\local\ltiservice\response();
        (new linksettings(new toolsettings()))->execute($response);

        $this->assertEquals(404, $response->get_code());
    }

    /**
     * Data provider for test_execute_unknown_link.
     *
     * @return array
     */
    public static function unknown_link_provider(): array {
        return [
            'GET' => ['GET'],
            'PUT' => ['PUT'],
        ];
    }
}
