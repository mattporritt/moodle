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

namespace core_ltix\local\ltiservice;

use core_ltix\local\lticore\lti_version;
use core_ltix\local\lticore\message\context\collection\launch_context;
use core_ltix\local\lticore\message\context\collection\substitution_context;
use core_ltix\local\lticore\message\context\item\course_context;
use core_ltix\local\lticore\message\context\item\message_context;
use core_ltix\local\lticore\message\context\item\tool_context;
use core_ltix\local\lticore\message\context\item\user_context;
use core_ltix\local\lticore\message\substitution\factory\variable_substitutor_factory;
use core_ltix\local\lticore\message\type\message_type_factory;
use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/ltix/tests/fixtures/legacy_service_plugins_trait.php');

/**
 * Tests covering plugin_substitution_service, using the installed service plugins.
 *
 * @package    core_ltix
 * @copyright  2027 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(plugin_substitution_service::class)]
#[CoversClass(service_plugin_registry::class)]
final class plugin_substitution_service_test extends \advanced_testcase {
    use \core_ltix\tests\legacy_service_plugins_trait;

    #[\Override]
    protected function tearDown(): void {
        $this->restore_legacy_service_plugins();
        parent::tearDown();
    }

    /**
     * Build the context for an LTI 1.3 launch of a new tool by a student.
     *
     * @return array the course and the launch context.
     */
    private function create_launch(): array {
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course);
        $ltigenerator = $this->getDataGenerator()->get_plugin_generator('core_ltix');
        $typeid = $ltigenerator->create_tool_types([
            'name' => 'Test tool',
            'baseurl' => 'https://tool.example.com',
            'lti_ltiversion' => '1.3.0',
        ]);
        $toolconfig = (object) ['tool' => \core_ltix\helper::get_type($typeid), 'toolproxy' => null];

        $launchcontext = launch_context::instance(
            new message_context(\core\di::get(message_type_factory::class)->from_string('LtiResourceLinkRequest')),
            new tool_context($toolconfig),
            new course_context($course),
            new user_context($user),
        );

        return [$course, $launchcontext];
    }

    /**
     * Substitute parameters using a substitutor built through dependency injection.
     *
     * @param array $params the parameters.
     * @param launch_context $launchcontext the launch context.
     * @return array the substituted parameters.
     */
    private function substitute(array $params, launch_context $launchcontext): array {
        $substitutor = \core\di::get(variable_substitutor_factory::class)->get_for_version(lti_version::LTI_VERSION_1P3);

        return $substitutor->substitute($params, substitution_context::for_parameter_pipeline([], $launchcontext));
    }

    /**
     * A substitutor built through dependency injection resolves variables owned by service plugins.
     */
    public function test_substitutes_service_plugin_variables(): void {
        $this->resetAfterTest();
        [$course, $launchcontext] = $this->create_launch();

        $result = $this->substitute(
            [
                'memberships' => '$ToolProxyBinding.memberships.url',
                'unknown' => '$Not.a.variable',
            ],
            $launchcontext,
        );

        $this->assertStringContainsString("/CourseSection/{$course->id}/", $result['memberships']);
        $this->assertSame('$Not.a.variable', $result['unknown']);
    }

    /**
     * Third-party plugins of the deprecated ltiservice type still resolve their variables.
     */
    public function test_substitutes_legacy_service_plugin_variables(): void {
        $this->resetAfterTest();
        $this->install_legacy_service_plugins(['legacyvariable']);
        [, $launchcontext] = $this->create_launch();

        $result = $this->substitute(['legacy' => '$Legacyfixture.variable'], $launchcontext);

        $this->assertSame('legacy value', $result['legacy']);
        $this->assertDebuggingCalled(
            'The plugin ltiservice_legacyvariable is of the ltiservice plugin type, which is deprecated since Moodle 6.0. '
                . 'Move it to the ltixservice plugin type as ltixservice_legacyvariable.',
            DEBUG_DEVELOPER
        );
    }

    /**
     * An unknown variable is left unchanged when the launch has no course or user.
     */
    public function test_unknown_variable_needs_no_course_or_user(): void {
        $this->resetAfterTest();
        $toolconfig = (object) ['tool' => (object) ['id' => 1, 'toolproxyid' => null], 'toolproxy' => null];
        $launchcontext = launch_context::instance(
            new message_context(\core\di::get(message_type_factory::class)->from_string('LtiResourceLinkRequest')),
            new tool_context($toolconfig),
        );

        $result = $this->substitute(['unknown' => '$Not.a.variable'], $launchcontext);

        $this->assertSame('$Not.a.variable', $result['unknown']);
    }
}
