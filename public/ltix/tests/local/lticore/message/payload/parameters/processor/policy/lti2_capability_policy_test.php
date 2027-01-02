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

namespace core_ltix\local\lticore\message\payload\parameters\processor\policy;

use core_ltix\local\lticore\lti_version;
use core_ltix\local\lticore\message\context\collection\launch_context;
use core_ltix\local\lticore\message\context\item\message_context;
use core_ltix\local\lticore\message\context\item\tool_context;
use core_ltix\local\lticore\message\type\message_type_factory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests covering lti2_capability_policy.
 *
 * @package    core_ltix
 * @copyright  2027 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(lti2_capability_policy::class)]
final class lti2_capability_policy_test extends \basic_testcase {
    /**
     * Test which parameters are kept.
     *
     * @param lti_version $version the LTI version of the tool.
     * @param string|null $capabilities the enabled capabilities of the tool.
     * @param string[] $expected the keys which are expected to be kept.
     */
    #[DataProvider('capability_provider')]
    public function test_process(lti_version $version, ?string $capabilities, array $expected): void {
        $params = [
            'user_id' => '2',
            'lis_person_name_full' => 'John Doe',
            'lis_person_contact_email_primary' => 'john@example.com',
            'context_id' => '3',
            'context_type' => 'CourseSection',
            'ext_user_username' => 'johndoe',
            'ext_lms' => 'moodle-2',
            'custom_foo' => 'bar',
        ];
        $tool = (object) ['ltiversion' => $version->value, 'enabledcapability' => $capabilities];
        $messagetypes = \core\di::get(message_type_factory::class);
        $launchcontext = launch_context::instance(
            new message_context($messagetypes->from_string('LtiResourceLinkRequest')),
            new tool_context((object) ['tool' => $tool]),
        );

        $result = (new lti2_capability_policy())->process($params, $launchcontext);

        $this->assertSame(array_intersect_key($params, array_flip($expected)), $result);
    }

    /**
     * Provider for test_process.
     *
     * @return array[]
     */
    public static function capability_provider(): array {
        $all = [
            'user_id',
            'lis_person_name_full',
            'lis_person_contact_email_primary',
            'context_id',
            'context_type',
            'ext_user_username',
            'ext_lms',
            'custom_foo',
        ];

        return [
            'No capabilities' => [lti_version::LTI_VERSION_2, null, ['ext_lms', 'custom_foo']],
            'Some capabilities' => [
                lti_version::LTI_VERSION_2,
                "Person.name.full\nContext.id",
                ['lis_person_name_full', 'context_id', 'ext_lms', 'custom_foo'],
            ],
            'Unknown capability' => [lti_version::LTI_VERSION_2, 'Person.shoe.size', ['ext_lms', 'custom_foo']],
            'LTI 1.1 is not affected' => [lti_version::LTI_VERSION_1, null, $all],
            'LTI 1.3 is not affected' => [lti_version::LTI_VERSION_1P3, null, $all],
        ];
    }
}
