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

namespace core_ltix\local\lticore\message\payload\parameters\pipeline\factory;

use core_ltix\constants;
use core_ltix\local\lticore\lti_version;
use core_ltix\local\lticore\message\context\collection\launch_context;
use core_ltix\local\lticore\message\context\item\course_context;
use core_ltix\local\lticore\message\context\item\message_context;
use core_ltix\local\lticore\message\context\item\resource_link_context;
use core_ltix\local\lticore\message\context\item\tool_context;
use core_ltix\local\lticore\message\context\item\user_context;
use core_ltix\local\lticore\message\type\message_type_factory;
use core_ltix\local\lticore\repository\tool_registration_repository;
use core_ltix\local\placement\service\resource_link_manager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Runs the parameter pipelines as built by the DI container, with the installed service plugins.
 *
 * @package    core_ltix
 * @copyright  2027 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(parameters_builder_factory::class)]
final class parameters_pipeline_test extends \advanced_testcase {
    /**
     * Build the launch parameters of an activity for each LTI version.
     *
     * @param lti_version $version the LTI version.
     * @param string $messagetype the message type.
     * @param string $sourcedidkey the key the sourcedid is found under.
     */
    #[DataProvider('version_provider')]
    public function test_build_for_activity(lti_version $version, string $messagetype, string $sourcedidkey): void {
        $this->resetAfterTest();

        $tool = $version === lti_version::LTI_VERSION_2
            ? ['toolproxyid' => $this->create_tool_proxy(), 'enabledcapability' => 'BasicOutcome.sourcedId']
            : [];
        [$params, $activity] = $this->build_parameters($version, $messagetype, $tool);

        $sourcedid = json_decode($sourcedidkey === 'lis_result_sourcedid'
            ? $params[$sourcedidkey]
            : $params['https://purl.imsglobal.org/spec/lti-bo/claim/basicoutcome']['lis_result_sourcedid']);
        $this->assertSame((string) $activity->id, $sourcedid->data->instanceid);
    }

    /**
     * An LTI 2.0 tool only gets the parameters its enabled capabilities allow.
     */
    public function test_build_for_lti2_tool_with_limited_capabilities(): void {
        $this->resetAfterTest();

        [$params] = $this->build_parameters(lti_version::LTI_VERSION_2, 'basic-lti-launch-request', [
            'toolproxyid' => $this->create_tool_proxy(),
            'enabledcapability' => "Context.id\nResourceLink.id",
        ]);

        $this->assertEqualsCanonicalizing([
            'context_id',
            'custom_userid',
            'ext_lms',
            'launch_presentation_document_target',
            'launch_presentation_locale',
            'launch_presentation_return_url',
            'tool_consumer_info_product_family_code',
            'tool_consumer_info_version',
            'tool_consumer_instance_description',
            'tool_consumer_instance_guid',
            'tool_consumer_instance_name',
        ], array_keys($params));
        // The variable is for a capability which isn't enabled, so it's left as it is.
        $this->assertSame('$User.id', $params['custom_userid']);
    }

    /**
     * An LTI 2.0 tool gets the parameters its tool proxy registered.
     */
    public function test_build_for_lti2_tool_with_proxy_parameters(): void {
        global $USER;

        $this->resetAfterTest();

        [$params] = $this->build_parameters(lti_version::LTI_VERSION_2, 'basic-lti-launch-request', [
            'toolproxyid' => $this->create_tool_proxy(),
            'enabledcapability' => 'Context.id',
            'parameter' => "proxyParam=fromproxy\nproxyuser=\$User.username\nuserid=overridden",
        ]);

        // Both the registered and the normalised key are sent.
        $this->assertSame('fromproxy', $params['custom_proxyParam']);
        $this->assertSame('fromproxy', $params['custom_proxyparam']);
        // A variable named by a proxy parameter is replaced, although it isn't in the enabled capabilities.
        $this->assertSame($USER->username, $params['custom_proxyuser']);
        // The custom parameters of the tool take precedence over those of the proxy.
        $this->assertSame('$User.id', $params['custom_userid']);
        $this->assertArrayNotHasKey('lis_person_name_full', $params);
    }

    /**
     * An LTI 1.1 tool gets the name and email of the user when its stored settings say to always send them.
     */
    public function test_build_for_lti1_tool_sharing_name_and_email(): void {
        global $USER;

        $this->resetAfterTest();

        [$params] = $this->build_parameters(lti_version::LTI_VERSION_1, 'basic-lti-launch-request');

        $this->assertSame(fullname($USER), $params['lis_person_name_full']);
        $this->assertSame($USER->username, $params['ext_user_username']);
        $this->assertSame($USER->email, $params['lis_person_contact_email_primary']);
    }

    /**
     * The LTI 1.3 parameters hold no user data, as it is added when the user is authenticated.
     */
    public function test_build_for_lti1p3_tool_without_user_data(): void {
        $this->resetAfterTest();

        [$params] = $this->build_parameters(lti_version::LTI_VERSION_1P3, 'LtiResourceLinkRequest');

        $lis = $params['https://purl.imsglobal.org/spec/lti/claim/lis'] ?? [];
        $ext = $params['https://purl.imsglobal.org/spec/lti/claim/ext'] ?? [];
        $this->assertArrayNotHasKey('person_sourcedid', $lis);
        $this->assertArrayNotHasKey('user_username', $ext);
    }

    /**
     * Create a tool proxy for an LTI 2.0 tool.
     *
     * @return int the id of the tool proxy.
     */
    private function create_tool_proxy(): int {
        global $DB;

        $this->getDataGenerator()->get_plugin_generator('core_ltix')->create_tool_proxies([]);

        return (int) $DB->get_field('lti_tool_proxies', 'id', [], MUST_EXIST);
    }

    /**
     * Build the launch parameters for a student opening an activity of a new tool.
     *
     * @param lti_version $version the LTI version.
     * @param string $messagetype the message type.
     * @param array $tool extra data of the tool.
     * @return array the parameters and the activity.
     */
    private function build_parameters(lti_version $version, string $messagetype, array $tool = []): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_and_enrol($course, 'student', ['idnumber' => 'S1']);
        $this->setUser($user);

        $typeid = $generator->get_plugin_generator('core_ltix')->create_tool_types($tool + [
            'name' => 'Tool',
            'baseurl' => 'https://tool.example.com',
            'ltiversion' => $version->value,
            'lti_organizationid' => 'https://platform.example.com',
            'lti_customparameters' => 'userid=$User.id',
        ]);
        $activity = $generator->create_module('lti', [
            'course' => $course->id,
            'typeid' => $typeid,
            'instructorchoiceacceptgrades' => constants::LTI_SETTING_ALWAYS,
        ]);
        $link = resource_link_manager::get_resource_link_by_item(
            component: 'mod_lti',
            itemtype: 'mod_lti:activityplacement',
            itemid: $activity->cmid,
        );

        $messagetypes = \core\di::get(message_type_factory::class);
        $launchcontext = launch_context::instance(
            new message_context($messagetypes->from_string($messagetype)),
            new course_context($course),
            new user_context($user),
            new resource_link_context($link),
            new tool_context(\core\di::get(tool_registration_repository::class)->get_by_id($typeid)),
        );

        $params = \core\di::get(parameters_builder_factory::class)
            ->create_for($version, $messagetypes->from_string($messagetype))
            ->build($launchcontext);

        return [$params, $activity];
    }

    /**
     * Provider for test_build_for_activity.
     *
     * @return array[]
     */
    public static function version_provider(): array {
        return [
            'LTI 1.1' => [lti_version::LTI_VERSION_1, 'basic-lti-launch-request', 'lis_result_sourcedid'],
            'LTI 1.3' => [lti_version::LTI_VERSION_1P3, 'LtiResourceLinkRequest', 'claim'],
            'LTI 2.0' => [lti_version::LTI_VERSION_2, 'basic-lti-launch-request', 'lis_result_sourcedid'],
        ];
    }
}
