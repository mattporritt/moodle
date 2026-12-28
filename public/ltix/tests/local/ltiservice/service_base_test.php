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

use core_ltix\local\lticore\message\context\collection\launch_context;
use core_ltix\local\lticore\message\context\item\course_context;
use core_ltix\local\lticore\message\context\item\message_context;
use core_ltix\local\lticore\message\context\item\resource_link_context;
use core_ltix\local\lticore\message\context\item\user_context;
use core_ltix\local\lticore\message\type\message_type_factory;
use core_ltix\local\lticore\models\resource_link;
use core_ltix\local\placement\service\resource_link_manager;

/**
 * Tests for the launch methods of the ltixservice base classes.
 *
 * Core services only implement get_launch_params() and parse_val(). The deprecated get_launch_parameters() and
 * parse_value() must give launches that still use them the same parameters, and plugins that only override the
 * deprecated methods must keep working through both.
 *
 * @package    core_ltix
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \core_ltix\local\ltiservice\service_base
 * @covers     \core_ltix\local\ltiservice\resource_base
 */
final class service_base_test extends \advanced_testcase {
    /**
     * Creates a tool with the services enabled, a course and an lti activity using the tool.
     *
     * @return array [course, user, tool id, lti activity, resource link]
     */
    private function create_launch_fixtures(): array {
        $this->setAdminUser();

        $type = (object) [
            'state' => \core_ltix\constants::LTI_TOOL_STATE_CONFIGURED,
            'name' => 'Test tool',
            'description' => 'Example description',
            'baseurl' => 'https://example.com/tool',
            'coursevisible' => \core_ltix\constants::LTI_COURSEVISIBLE_PRECONFIGURED,
        ];
        $config = (object) [
            'lti_coursevisible' => \core_ltix\constants::LTI_COURSEVISIBLE_PRECONFIGURED,
            'ltixservice_gradesynchronization' => 2,
            'ltixservice_memberships' => 1,
            'ltixservice_toolsettings' => 1,
        ];
        $typeid = \core_ltix\helper::add_type($type, $config);
        $this->create_activity_placement($typeid);

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $lti = $this->getDataGenerator()->create_module('lti', [
            'course' => $course->id,
            'typeid' => $typeid,
            'instructorchoiceacceptgrades' => \core_ltix\constants::LTI_SETTING_NEVER,
        ]);
        $link = $this->move_link_id($lti);

        return [$course, $user, $typeid, $lti, $link];
    }

    /**
     * Gives the resource link of an activity an id which is not the activity id.
     *
     * @param \stdClass $lti The lti activity.
     * @return resource_link The link.
     */
    private function move_link_id(\stdClass $lti): resource_link {
        global $DB;

        $link = resource_link_manager::get_resource_link_by_item('mod_lti', 'mod_lti:activityplacement', $lti->cmid);
        $DB->set_field('lti_resource_link', 'id', $lti->id + 1000, ['id' => $link->get('id')]);
        return new resource_link($lti->id + 1000);
    }

    /**
     * Build a launch context for a resource link launch.
     *
     * @param \stdClass $course The course.
     * @param resource_link|null $link The link, if the launch has one.
     * @param string $messagetype The message type.
     * @return launch_context
     */
    private function create_launch_context(
        \stdClass $course,
        ?resource_link $link,
        string $messagetype = 'basic-lti-launch-request',
    ): launch_context {
        $messagetype = \core\di::get(message_type_factory::class)->from_string($messagetype);
        $contexts = [new course_context($course)];
        if ($link) {
            $contexts[] = new resource_link_context($link);
        }
        return launch_context::instance(new message_context($messagetype), ...$contexts);
    }

    /**
     * Enables the activity placement of a tool in every course.
     *
     * @param int $typeid The tool ID.
     */
    private function create_activity_placement(int $typeid): void {
        global $DB;

        $this->getDataGenerator()->get_plugin_generator('core_ltix')->create_tool_placements([
            'toolid' => $typeid,
            'placementtypeid' => $DB->get_field('lti_placement_type', 'id', ['type' => 'mod_lti:activityplacement']),
            'config_default_usage' => 'enabled',
        ]);
    }

    /**
     * The deprecated methods carry the deprecated attribute, so tooling and callers can see they are deprecated.
     *
     * @param string $class The class declaring the method.
     * @param string $method The deprecated method.
     * @param string $replacement The replacement the attribute points to.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('deprecated_method_provider')]
    public function test_deprecated_methods_have_the_deprecated_attribute(
        string $class,
        string $method,
        string $replacement,
    ): void {
        $attributes = (new \ReflectionMethod($class, $method))->getAttributes(\core\attribute\deprecated::class);
        $this->assertCount(1, $attributes);

        $attribute = $attributes[0]->newInstance();
        $this->assertSame('6.0', $attribute->since);
        $this->assertSame($replacement, $attribute->replacement);
    }

    /**
     * Provides the deprecated methods of the service and resource base classes.
     *
     * @return array
     */
    public static function deprecated_method_provider(): array {
        return [
            'service get_launch_parameters' => [
                \core_ltix\local\ltiservice\service_base::class,
                'get_launch_parameters',
                'service_base::get_launch_params()',
            ],
            'service parse_value' => [
                \core_ltix\local\ltiservice\service_base::class,
                'parse_value',
                'service_base::parse_val()',
            ],
            'resource parse_value' => [
                \core_ltix\local\ltiservice\resource_base::class,
                'parse_value',
                'resource_base::parse_val()',
            ],
        ];
    }

    /**
     * The deprecated get_launch_parameters() returns what get_launch_params() returns for the same launch.
     */
    public function test_get_launch_parameters_delegates_to_get_launch_params(): void {
        $this->resetAfterTest();
        [$course, $user, $typeid, $lti, $link] = $this->create_launch_fixtures();

        $expectedkeys = [
            'ltixservice_gradebookservices' => ['gradebookservices_scope', 'lineitems_url'],
            'ltixservice_memberships' => ['context_memberships_url', 'context_memberships_v2_url', 'context_memberships_versions'],
            'ltixservice_toolsettings' => ['system_setting_url', 'context_setting_url', 'link_setting_url'],
        ];
        $launchcontext = $this->create_launch_context($course, $link);

        $found = [];
        foreach (\core_ltix\helper::get_services() as $service) {
            $deprecated = $service->get_launch_parameters(
                'basic-lti-launch-request',
                $course->id,
                $user->id,
                $typeid,
                $lti->id
            );

            $service->set_type(\core_ltix\helper::get_type($typeid));
            $service->set_typeconfig(\core_ltix\helper::get_type_config($typeid));
            $this->assertEquals($service->get_launch_params($launchcontext), $deprecated);

            if (isset($expectedkeys[$service->get_component_id()])) {
                foreach ($expectedkeys[$service->get_component_id()] as $key) {
                    $this->assertArrayHasKey($key, $deprecated, $service->get_component_id());
                }
                $found[] = $service->get_component_id();
            }
        }
        $this->assertEqualsCanonicalizing(array_keys($expectedkeys), $found);
    }

    /**
     * The deprecated get_launch_parameters() sends nothing for a service that is not enabled for the tool.
     */
    public function test_get_launch_parameters_for_a_tool_without_the_services(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $type = (object) [
            'state' => \core_ltix\constants::LTI_TOOL_STATE_CONFIGURED,
            'name' => 'Plain tool',
            'baseurl' => 'https://example.com/plain',
            'coursevisible' => \core_ltix\constants::LTI_COURSEVISIBLE_PRECONFIGURED,
        ];
        $typeid = \core_ltix\helper::add_type($type, (object) ['lti_coursevisible' => $type->coursevisible]);
        $this->create_activity_placement($typeid);
        $course = $this->getDataGenerator()->create_course();
        $lti = $this->getDataGenerator()->create_module('lti', ['course' => $course->id, 'typeid' => $typeid]);

        foreach (\core_ltix\helper::get_services() as $service) {
            $this->assertSame([], $service->get_launch_parameters(
                'basic-lti-launch-request',
                $course->id,
                2,
                $typeid,
                $lti->id
            ), $service->get_component_id());
        }
    }

    /**
     * The deprecated parse_value() resolves the same variables as parse_val(), for the current course and request.
     */
    public function test_parse_value_delegates_to_parse_val(): void {
        global $COURSE;

        $this->resetAfterTest();
        [$course, $user, $typeid, $lti, $link] = $this->create_launch_fixtures();

        $COURSE = $course;
        $_GET['id'] = $lti->cmid;

        $launchcontext = $this->create_launch_context($course, $link);

        $variables = [
            'ltixservice_gradebookservices' => '$LineItems.url',
            'ltixservice_memberships' => '$ToolProxyBinding.memberships.url',
        ];
        $resolved = [];
        foreach (\core_ltix\helper::get_services() as $service) {
            if (!isset($variables[$service->get_component_id()])) {
                continue;
            }
            $service->set_type(\core_ltix\helper::get_type($typeid));

            $value = $service->parse_value($variables[$service->get_component_id()]);

            $this->assertNotEquals($variables[$service->get_component_id()], $value, $service->get_component_id());
            $this->assertStringContainsString('/ltix/services.php/', $value);
            $this->assertEquals($service->parse_val($variables[$service->get_component_id()], $launchcontext), $value);
            $resolved[] = $service->get_component_id();
        }
        $this->assertEqualsCanonicalizing(array_keys($variables), $resolved);
    }

    /**
     * With only lti_message_hint in the request, as in an LTI 1.3 launch, the link and grade URLs have the activity's ids.
     */
    public function test_parse_value_reads_the_activity_from_the_message_hint(): void {
        global $COURSE, $DB;

        $this->resetAfterTest();
        [$course, , $typeid] = $this->create_launch_fixtures();
        $lti = $this->getDataGenerator()->create_module('lti', [
            'course' => $course->id,
            'typeid' => $typeid,
            'instructorchoiceacceptgrades' => \core_ltix\constants::LTI_SETTING_ALWAYS,
            'grade' => 100,
        ]);
        $this->move_link_id($lti);
        $itemid = $DB->get_field('grade_items', 'id', ['itemmodule' => 'lti', 'iteminstance' => $lti->id], MUST_EXIST);

        $COURSE = $course;
        $_GET = ['lti_message_hint' => json_encode(['cmid' => $lti->cmid])];

        $variables = [
            '$LtiLink.custom.url' => ['toolsettings', "/links/{$lti->id}/custom"],
            '$LtiLink.memberships.url' => ['memberships', "/links/{$lti->id}/memberships"],
            '$Results.url' => ['gradebookservices', "/{$course->id}/lineitems/{$itemid}/lineitem/results"],
            '$Scores.url' => ['gradebookservices', "/{$course->id}/lineitems/{$itemid}/lineitem/scores"],
        ];
        foreach ($variables as $variable => [$name, $path]) {
            $service = \core_ltix\helper::get_service_by_name($name);
            $service->set_type(\core_ltix\helper::get_type($typeid));
            $this->assertStringEndsWith('/ltix/services.php' . $path, $service->parse_value($variable), $variable);
        }
    }

    /**
     * The result and score URLs are empty for an activity without a grade item.
     */
    public function test_grade_variables_are_empty_without_a_grade_item(): void {
        global $COURSE, $DB;

        $this->resetAfterTest();
        [$course, , $typeid, $lti, $link] = $this->create_launch_fixtures();
        $this->assertFalse($DB->record_exists('grade_items', ['itemmodule' => 'lti', 'iteminstance' => $lti->id]));

        $COURSE = $course;
        $_GET = ['lti_message_hint' => json_encode(['cmid' => $lti->cmid])];

        $service = \core_ltix\helper::get_service_by_name('gradebookservices');
        $service->set_type(\core_ltix\helper::get_type($typeid));
        foreach (['$Results.url', '$Scores.url'] as $variable) {
            $this->assertSame('', $service->parse_value($variable), $variable);
            $this->assertSame('', $service->parse_val($variable, $this->create_launch_context($course, $link)), $variable);
        }
    }

    /**
     * Tools know a link by the activity id, in launch parameters and in service URLs.
     */
    public function test_link_urls_use_the_activity_id(): void {
        $this->resetAfterTest();
        [$course, , $typeid, $lti, $link] = $this->create_launch_fixtures();
        $launchcontext = $this->create_launch_context($course, $link);

        $variables = [
            'memberships' => ['$LtiLink.memberships.url', "/links/{$lti->id}/memberships"],
            'toolsettings' => ['$LtiLink.custom.url', "/links/{$lti->id}/custom"],
        ];
        foreach ($variables as $name => [$variable, $path]) {
            $service = \core_ltix\helper::get_service_by_name($name);
            $service->set_type(\core_ltix\helper::get_type($typeid));
            $this->assertStringEndsWith($path, $service->parse_val($variable, $launchcontext));
        }
    }

    /**
     * The grade variables resolve whenever the activity has a grade item.
     */
    public function test_grade_variables_resolve_for_a_graded_activity(): void {
        global $DB;

        $this->resetAfterTest();
        [$course, , $typeid] = $this->create_launch_fixtures();
        $lti = $this->getDataGenerator()->create_module('lti', [
            'course' => $course->id,
            'typeid' => $typeid,
            'instructorchoiceacceptgrades' => \core_ltix\constants::LTI_SETTING_ALWAYS,
            'grade' => 100,
        ]);
        $link = $this->move_link_id($lti);
        $itemid = $DB->get_field('grade_items', 'id', ['itemmodule' => 'lti', 'iteminstance' => $lti->id], MUST_EXIST);

        $service = \core_ltix\helper::get_service_by_name('gradebookservices');
        $service->set_type(\core_ltix\helper::get_type($typeid));
        foreach (['$LineItem.url', '$Results.url', '$Scores.url'] as $variable) {
            $value = $service->parse_val($variable, $this->create_launch_context($course, $link));
            $this->assertStringContainsString("/{$course->id}/lineitems/{$itemid}/lineitem", $value, $variable);
        }
    }

    /**
     * A launch without a link, such as deep linking, gets the course parameters and no link parameters.
     */
    public function test_launch_without_a_link(): void {
        $this->resetAfterTest();
        [$course, , $typeid] = $this->create_launch_fixtures();
        $launchcontext = $this->create_launch_context($course, null, 'ContentItemSelectionRequest');

        $params = [];
        foreach (\core_ltix\helper::get_services() as $service) {
            $service->set_type(\core_ltix\helper::get_type($typeid));
            $service->set_typeconfig(\core_ltix\helper::get_type_config($typeid));
            $params += $service->get_launch_params($launchcontext);

            $this->assertSame('', $service->parse_val('', $launchcontext));
            $service->parse_val('$LineItem.url $LtiLink.memberships.url $LtiLink.custom.url', $launchcontext);
        }

        $this->assertArrayHasKey('lineitems_url', $params);
        $this->assertArrayNotHasKey('lineitem_url', $params);
        $this->assertArrayNotHasKey('link_setting_url', $params);
    }

    /**
     * A plugin that only overrides get_launch_params() gets the user from callers of the deprecated method.
     */
    public function test_get_launch_parameters_passes_the_user(): void {
        $this->resetAfterTest();
        [$course, $user, $typeid] = $this->create_launch_fixtures();
        $service = new class extends service_base {
            #[\Override]
            public function get_resources() {
                return [];
            }

            #[\Override]
            public function get_launch_params(launch_context $launchcontext): array {
                return ['user' => $launchcontext->require(user_context::class)->user->id];
            }
        };

        $this->assertEquals(
            ['user' => $user->id],
            $service->get_launch_parameters('basic-lti-launch-request', $course->id, $user->id, $typeid)
        );
    }

    /**
     * A plugin that only overrides the deprecated service methods still adds parameters and substitutes variables.
     */
    public function test_service_with_only_the_deprecated_methods(): void {
        $this->resetAfterTest();
        [$course, , $typeid, $lti, $link] = $this->create_launch_fixtures();
        $service = new class extends service_base {
            #[\Override]
            public function get_resources() {
                return [];
            }

            #[\Override]
            public function get_launch_parameters($messagetype, $courseid, $userid, $typeid, $modlti = null) {
                $params = parent::get_launch_parameters($messagetype, $courseid, $userid, $typeid, $modlti);
                return $params + ['old' => "$messagetype $courseid $typeid $modlti"];
            }

            #[\Override]
            public function parse_value($value) {
                return str_replace('$Old.variable', 'substituted', parent::parse_value($value));
            }
        };
        $service->set_type(\core_ltix\helper::get_type($typeid));
        $launchcontext = $this->create_launch_context($course, $link);
        $expected = ['old' => "basic-lti-launch-request {$course->id} {$typeid} {$lti->id}"];

        $this->assertEquals($expected, $service->get_launch_params($launchcontext));
        $this->assertSame('substituted', $service->parse_val('$Old.variable', $launchcontext));
        // The old methods are still called directly by the launch code, too.
        $this->assertEquals(
            $expected,
            $service->get_launch_parameters('basic-lti-launch-request', $course->id, 2, $typeid, $lti->id)
        );
        $this->assertSame('substituted', $service->parse_value('$Old.variable'));
    }

    /**
     * A plugin resource that only overrides parse_value() still substitutes its variables.
     */
    public function test_resource_with_only_parse_value(): void {
        $this->resetAfterTest();
        [$course, , , , $link] = $this->create_launch_fixtures();
        $service = new class extends service_base {
            #[\Override]
            public function get_resources() {
                return [new class ($this) extends resource_base {
                    #[\Override]
                    public function execute($response) {
                    }

                    #[\Override]
                    public function parse_value($value) {
                        return str_replace('$Old.variable', 'substituted', parent::parse_value($value));
                    }
                }];
            }
        };

        $this->assertSame('substituted', $service->parse_val('$Old.variable', $this->create_launch_context($course, $link)));
        $this->assertSame('substituted', $service->parse_value('$Old.variable'));
    }

    /**
     * A plugin that overrides both old and new methods, calling the parents, does not loop.
     */
    public function test_plugin_overriding_old_and_new_methods(): void {
        $this->resetAfterTest();
        [$course, , $typeid, , $link] = $this->create_launch_fixtures();
        $service = new class extends service_base {
            #[\Override]
            public function get_resources() {
                return [new class ($this) extends resource_base {
                    #[\Override]
                    public function execute($response) {
                    }

                    #[\Override]
                    public function parse_value($value) { // phpcs:ignore Generic.CodeAnalysis.UselessOverridingMethod
                        return parent::parse_value($value);
                    }

                    #[\Override]
                    public function parse_val(string $value, launch_context $launchcontext): string {
                        return parent::parse_val($value, $launchcontext) . '!';
                    }
                }];
            }

            #[\Override]
            // phpcs:ignore Generic.CodeAnalysis.UselessOverridingMethod
            public function get_launch_parameters($messagetype, $courseid, $userid, $typeid, $modlti = null) {
                return parent::get_launch_parameters($messagetype, $courseid, $userid, $typeid, $modlti);
            }

            #[\Override]
            public function get_launch_params(launch_context $launchcontext): array {
                return parent::get_launch_params($launchcontext) + ['new' => '1'];
            }
        };
        $service->set_type(\core_ltix\helper::get_type($typeid));
        $launchcontext = $this->create_launch_context($course, $link);

        $this->assertEquals(['new' => '1'], $service->get_launch_params($launchcontext));
        $this->assertEquals(
            ['new' => '1'],
            $service->get_launch_parameters('basic-lti-launch-request', $course->id, 2, $typeid)
        );
        $this->assertSame('value!', $service->parse_val('value', $launchcontext));
        $this->assertSame('value', $service->parse_value('value'));
    }

    /**
     * The LTI 2.0 registration request carries the profile URL, which only the deprecated parse_value() can resolve.
     */
    public function test_registration_request_has_the_profile_url(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $toolproxy = (object) [
            'id' => 0,
            'guid' => 'abc',
            'secret' => 'def',
            'regurl' => 'https://example.com/register',
        ];
        $params = \core_ltix\helper::build_registration_request($toolproxy);

        $this->assertStringContainsString('/ltix/services.php/profile', $params['tc_profile_url']);
        $this->assertStringNotContainsString('$ToolConsumerProfile.url', $params['tc_profile_url']);
    }
}
