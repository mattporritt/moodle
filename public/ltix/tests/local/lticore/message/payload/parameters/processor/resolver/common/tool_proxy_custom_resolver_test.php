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

namespace core_ltix\local\lticore\message\payload\parameters\processor\resolver\common;

use core_ltix\local\lticore\message\context\collection\launch_context;
use core_ltix\local\lticore\message\context\item\message_context;
use core_ltix\local\lticore\message\context\item\tool_context;
use core_ltix\local\lticore\message\type\message_type_factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests covering tool_proxy_custom_resolver.
 *
 * @package    core_ltix
 * @copyright  2027 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(tool_proxy_custom_resolver::class)]
final class tool_proxy_custom_resolver_test extends \basic_testcase {
    /**
     * Test the parameters of the tool proxy are added, without replacing existing ones.
     *
     * @param string|null $parameter the parameters registered by the tool proxy.
     * @param array $expected the expected parameters.
     */
    #[DataProvider('parameter_provider')]
    public function test_process(?string $parameter, array $expected): void {
        $toolconfig = (object) ['tool' => (object) ['parameter' => $parameter]];
        $messagetypes = \core\di::get(message_type_factory::class);
        $launchcontext = launch_context::instance(
            new message_context($messagetypes->from_string('LtiResourceLinkRequest')),
            new tool_context($toolconfig),
        );

        $result = (new tool_proxy_custom_resolver())->process(['custom_foo' => 'existing'], $launchcontext);

        $this->assertSame($expected, $result);
    }

    /**
     * Provider for test_process.
     *
     * @return array[]
     */
    public static function parameter_provider(): array {
        return [
            'No parameters' => [null, ['custom_foo' => 'existing']],
            'New parameter' => ['bar=baz', ['custom_bar' => 'baz', 'custom_foo' => 'existing']],
            'Existing parameter wins' => [
                "foo=proxy\r\nbar=baz",
                ['custom_foo' => 'existing', 'custom_bar' => 'baz'],
            ],
        ];
    }
}
