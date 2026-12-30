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

namespace mod_lti;

use mod_lti_external;

defined('MOODLE_INTERNAL') || die();

global $CFG;

require_once($CFG->dirroot . '/mod/lti/locallib.php');

/**
 * Tests for the service URLs sent in LTI launches.
 *
 * @package    mod_lti
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversFunction('lti_get_launch_data')]
#[\PHPUnit\Framework\Attributes\CoversFunction('lti_split_custom_parameters')]
#[\PHPUnit\Framework\Attributes\CoversFunction('lti_build_content_item_selection_request')]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_lti\local\ltiservice\resource_base::class)]
final class launch_service_urls_test extends \advanced_testcase {
    /** @var string Custom parameters asking for each of the service URLs. */
    private const PROBES = "link_probe=\$LtiLink.custom.url\nmemberships_probe=\$LtiLink.memberships.url\n" .
        "lineitem_probe=\$LineItem.url\nresults_probe=\$Results.url\nscores_probe=\$Scores.url";

    /**
     * Data provider of the ways an activity is launched without its course module id in the request.
     *
     * @return array
     */
    public static function launch_provider(): array {
        return [
            'LTI 1.3 launch, graded' => ['1.3.0', false, true],
            'LTI 1.3 launch, not graded' => ['1.3.0', false, false],
            'LTI 1.1 launch, graded' => ['LTI-1p0', false, true],
            'LTI 1.1 launch, not graded' => ['LTI-1p0', false, false],
            'Web service, LTI 1.3, graded' => ['1.3.0', true, true],
            'Web service, LTI 1.1, graded' => ['LTI-1p0', true, true],
            'Web service, LTI 1.1, not graded' => ['LTI-1p0', true, false],
        ];
    }

    /**
     * The service URLs are those of the launched activity.
     *
     * @param string $ltiversion The LTI version of the tool.
     * @param bool $webservice Whether to launch through the web service.
     * @param bool $graded Whether the activity has a grade item.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('launch_provider')]
    public function test_service_urls(string $ltiversion, bool $webservice, bool $graded): void {
        global $CFG, $PAGE;
        $this->resetAfterTest();
        $this->setAdminUser();

        $generator = $this->getDataGenerator();
        $ltigenerator = $generator->get_plugin_generator('mod_lti');

        $course = $generator->create_course();
        $typeid = $ltigenerator->create_tool_types([
            'name' => 'Tool',
            'baseurl' => 'http://example.com/tool',
            'ltiversion' => $ltiversion,
            'clientid' => 'client',
            'state' => LTI_TOOL_STATE_CONFIGURED,
            'lti_acceptgrades' => $graded ? LTI_SETTING_ALWAYS : LTI_SETTING_NEVER,
            'lti_customparameters' => "memberships_probe=\$LtiLink.memberships.url\n" .
                "results_probe=\$Results.url\nscores_probe=\$Scores.url",
            'ltiservice_toolsettings' => 1,
            'ltiservice_memberships' => 1,
            'ltiservice_gradesynchronization' => 2,
        ]);
        $instance = $generator->create_module('lti', [
            'course' => $course->id,
            'typeid' => $typeid,
            'toolurl' => 'http://example.com/tool',
            'grade' => $graded ? 100 : 0,
            'instructorchoiceacceptgrades' => $graded ? LTI_SETTING_ALWAYS : LTI_SETTING_NEVER,
        ]);
        $item = \grade_item::fetch(['itemmodule' => 'lti', 'iteminstance' => $instance->id]);
        $this->assertSame($graded, (bool) $item);

        if ($webservice) {
            $result = mod_lti_external::get_tool_launch_data($instance->id);
            $params = array_column($result['parameters'], 'value', 'name');
        } else {
            $PAGE->set_course($course);
            $instance->cmid = get_coursemodule_from_instance('lti', $instance->id)->id;
            [, $params] = lti_get_launch_data($instance, 'nonce');
        }
        if (isset($params['id_token'])) {
            $params = $this->get_custom_claim_params($params['id_token']);
        }

        $services = "{$CFG->wwwroot}/mod/lti/services.php";
        $link = "{$services}/links/{$instance->id}";
        $this->assertEquals("{$link}/custom", $params['custom_link_setting_url']);
        $this->assertEquals("{$link}/memberships", $params['custom_memberships_probe']);

        if (!$graded) {
            $this->assertEmpty($params['custom_lineitem_url'] ?? '');
            $this->assertEmpty($params['custom_results_probe']);
            $this->assertEmpty($params['custom_scores_probe']);
            return;
        }

        $lineitem = "{$services}/{$course->id}/lineitems/{$item->id}/lineitem";
        $this->assertEquals("{$lineitem}?type_id={$typeid}", $params['custom_lineitem_url']);
        $this->assertEquals("{$lineitem}/results", $params['custom_results_probe']);
        $this->assertEquals("{$lineitem}/scores", $params['custom_scores_probe']);
    }

    /**
     * Variables set in the activity's own custom parameters resolve to the URLs of that activity.
     */
    public function test_activity_custom_parameters(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();

        [$course, $instance] = $this->create_activity('LTI-1p0', '', [
            'instructorcustomparameters' => self::PROBES,
        ]);
        $item = \grade_item::fetch(['itemmodule' => 'lti', 'iteminstance' => $instance->id]);

        $result = mod_lti_external::get_tool_launch_data($instance->id);
        $params = array_column($result['parameters'], 'value', 'name');

        $services = "{$CFG->wwwroot}/mod/lti/services.php";
        $lineitem = "{$services}/{$course->id}/lineitems/{$item->id}/lineitem";
        $this->assertEquals("{$services}/links/{$instance->id}/custom", $params['custom_link_probe']);
        $this->assertEquals("{$services}/links/{$instance->id}/memberships", $params['custom_memberships_probe']);
        $this->assertStringStartsWith("{$lineitem}?type_id=", $params['custom_lineitem_probe']);
        $this->assertEquals("{$lineitem}/results", $params['custom_results_probe']);
        $this->assertEquals("{$lineitem}/scores", $params['custom_scores_probe']);
    }

    /**
     * An activity with no tool type cannot use the grade services, so no URLs are sent for them.
     */
    public function test_grade_service_urls_without_tool_type(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('lti', [
            'course' => $course->id,
            'typeid' => 0,
            'toolurl' => 'http://example.com/tool',
            'grade' => 100,
            'instructorchoiceacceptgrades' => LTI_SETTING_ALWAYS,
            'instructorcustomparameters' => "lineitem_probe=\$LineItem.url\nresults_probe=\$Results.url\n" .
                "scores_probe=\$Scores.url",
        ]);
        $this->assertNotFalse(\grade_item::fetch(['itemmodule' => 'lti', 'iteminstance' => $instance->id]));

        $result = mod_lti_external::get_tool_launch_data($instance->id);
        $params = array_column($result['parameters'], 'value', 'name');

        $this->assertSame('', $params['custom_lineitem_probe']);
        $this->assertSame('', $params['custom_results_probe']);
        $this->assertSame('', $params['custom_scores_probe']);
        $this->assertDebuggingNotCalled();
    }

    /**
     * Data provider of the request parameters which identify the activity being launched.
     *
     * @return array
     */
    public static function request_provider(): array {
        return [
            'Course module id' => ['id'],
            'LTI message hint' => ['lti_message_hint'],
        ];
    }

    /**
     * A caller which does not give the activity gets the one named in the request.
     *
     * @param string $parameter The request parameter holding the course module id.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('request_provider')]
    public function test_activity_read_from_request(string $parameter): void {
        global $CFG, $COURSE;
        $this->resetAfterTest();
        $this->setAdminUser();

        [$course, $instance, $typeid] = $this->create_activity('LTI-1p0');
        $item = \grade_item::fetch(['itemmodule' => 'lti', 'iteminstance' => $instance->id]);
        $COURSE = $course;
        $cmid = $instance->cmid;
        $_GET[$parameter] = $parameter === 'id' ? $cmid : json_encode(['cmid' => $cmid]);

        $params = lti_split_custom_parameters(null, lti_get_type($typeid), [], self::PROBES);

        $services = "{$CFG->wwwroot}/mod/lti/services.php";
        $lineitem = "{$services}/{$course->id}/lineitems/{$item->id}/lineitem";
        $this->assertEquals("{$services}/links/{$instance->id}/custom", $params['custom_link_probe']);
        $this->assertEquals("{$services}/links/{$instance->id}/memberships", $params['custom_memberships_probe']);
        $this->assertEquals("{$lineitem}?type_id={$typeid}", $params['custom_lineitem_probe']);
        $this->assertEquals("{$lineitem}/results", $params['custom_results_probe']);
        $this->assertEquals("{$lineitem}/scores", $params['custom_scores_probe']);
    }

    /**
     * Data provider of the values of the content selection page's id parameter, which is a tool type id.
     *
     * @return array
     */
    public static function content_selection_id_provider(): array {
        return [
            'Matching the course module of an activity' => [true],
            'Matching no course module' => [false],
        ];
    }

    /**
     * Content selection launches no activity, so the request's id is not read as a course module id.
     *
     * @param bool $matchescm Whether the id in the request is also the course module id of an activity.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('content_selection_id_provider')]
    public function test_content_selection(bool $matchescm): void {
        global $COURSE;
        $this->resetAfterTest();
        $this->setAdminUser();

        [$course, $instance, $typeid] = $this->create_activity('LTI-1p0', self::PROBES);
        $COURSE = $course;
        $_GET['id'] = $matchescm ? $instance->cmid : $instance->cmid + 1000;

        $returnurl = new \moodle_url('/mod/lti/contentitem_return.php');
        $params = lti_build_content_item_selection_request($typeid, $course, $returnurl)->params;

        $this->assertSame('', $params['custom_link_probe']);
        $this->assertSame('', $params['custom_memberships_probe']);
        $this->assertSame('', $params['custom_lineitem_probe']);
        $this->assertSame('', $params['custom_results_probe']);
        $this->assertSame('', $params['custom_scores_probe']);
    }

    /**
     * Create a graded activity which uses a tool with all the services enabled.
     *
     * @param string $ltiversion The LTI version of the tool.
     * @param string $toolparameters The custom parameters of the tool.
     * @param array $record Extra fields of the activity.
     * @return array The course, the activity and the tool type id.
     */
    private function create_activity(string $ltiversion, string $toolparameters = '', array $record = []): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $typeid = $generator->get_plugin_generator('mod_lti')->create_tool_types([
            'name' => 'Tool',
            'baseurl' => 'http://example.com/tool',
            'ltiversion' => $ltiversion,
            'clientid' => 'client',
            'state' => LTI_TOOL_STATE_CONFIGURED,
            'lti_acceptgrades' => LTI_SETTING_ALWAYS,
            'lti_customparameters' => $toolparameters,
            'ltiservice_toolsettings' => 1,
            'ltiservice_memberships' => 1,
            'ltiservice_gradesynchronization' => 2,
        ]);
        $instance = $generator->create_module('lti', $record + [
            'course' => $course->id,
            'typeid' => $typeid,
            'toolurl' => 'http://example.com/tool',
            'grade' => 100,
            'instructorchoiceacceptgrades' => LTI_SETTING_ALWAYS,
        ]);
        $instance->cmid = get_coursemodule_from_instance('lti', $instance->id)->id;

        return [$course, $instance, $typeid];
    }

    /**
     * The custom parameters of an LTI 1.3 launch, named as they are in an LTI 1.1 launch.
     *
     * @param string $idtoken The id_token sent to the tool.
     * @return array
     */
    private function get_custom_claim_params(string $idtoken): array {
        $payload = explode('.', $idtoken)[1];
        $claims = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);
        $custom = $claims['https://purl.imsglobal.org/spec/lti/claim/custom'];
        $params = array_combine(array_map(fn($key) => "custom_{$key}", array_keys($custom)), $custom);

        // The line item URL is sent in the grade services claim instead.
        $params['custom_lineitem_url'] = $claims['https://purl.imsglobal.org/spec/lti-ags/claim/endpoint']['lineitem'] ?? '';

        return $params;
    }
}
