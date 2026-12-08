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

namespace mod_lti\characterisation;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/characterisation_trait.php');
require_once(__DIR__ . '/service_calls_trait.php');
require_once($CFG->dirroot . '/ltix/tests/fixtures/legacy_service_plugins_trait.php');

/**
 * Characterisation test: the services endpoint answers the same at the new URL and at the old one.
 *
 * Tools configured before the services moved to core_ltix still call /mod/lti/services.php, so both URLs run the same code. These
 * tests run the endpoint scripts in process, with a bearer token as a tool sends, and hold the answers of the two URLs together.
 *
 * @package    mod_lti
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class service_urls_test extends \advanced_testcase {
    use characterisation_trait;
    use service_calls_trait;
    use \core_ltix\tests\legacy_service_plugins_trait;

    /** @var string The NRPS scope. */
    private const NRPS_SCOPE = 'https://purl.imsglobal.org/spec/lti-nrps/scope/contextmembership.readonly';
    /** @var string The NRPS media type for a membership container. */
    private const NRPS_TYPE = 'application/vnd.ims.lti-nrps.v2.membershipcontainer+json';

    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stdClass The student. */
    private \stdClass $student;

    #[\Override]
    protected function tearDown(): void {
        $this->restore_legacy_service_plugins();
        parent::tearDown();
    }

    /**
     * Create a course with a student, and an LTI 1.3 tool that has the names and roles service switched on.
     *
     * @return int the tool.
     */
    private function create_course_and_tool(): int {
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course();
        $this->student = $generator->create_user(['firstname' => 'Sam', 'lastname' => 'Student']);
        $generator->enrol_user($this->student->id, $this->course->id, 'student');
        return $this->lti_create_tool([
            'name' => 'Service tool', 'baseurl' => 'https://tool.example.com/launch', 'state' => 1, 'lti_ltiversion' => '1.3.0',
            'lti_clientid' => 'service-client', 'lti_initiatelogin' => 'https://tool.example.com/login',
            'lti_redirectionuris' => 'https://tool.example.com/redirect', 'lti_keytype' => 'JWK_KEYSET',
            'lti_publickeyset' => 'https://tool.example.com/jwks', 'lti_sendname' => 1,
        ] + $this->lti_service_setting('memberships', 1));
    }

    /**
     * Run the services endpoint script as a tool calls it.
     *
     * @param string $pathinfo the path after services.php.
     * @param string $accept the Accept header.
     * @param string|null $token the bearer token, or null to send none.
     * @param array $get query parameters.
     * @return array [the output of the script, the exception it raised or null]
     */
    private function call_services_script(string $pathinfo, string $accept, ?string $token = null, array $get = []): array {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['PATH_INFO'] = $pathinfo;
        $_SERVER['HTTP_ACCEPT'] = $accept;
        $_SERVER['REQUEST_URI'] = $this->lti_services_script() . $pathinfo;
        if ($token !== null) {
            $_SERVER['HTTP_Authorization'] = 'Bearer ' . $token;
        }
        try {
            return $this->lti_run_script($this->lti_services_script(), $get);
        } finally {
            $this->lti_clear_request();
        }
    }

    /**
     * Provide the directories that serve the service endpoints, the new one and the old one.
     *
     * @return \Generator
     */
    public static function endpoint_dir_provider(): \Generator {
        yield from self::lti_endpoint_dir_provider();
    }

    /**
     * The names and roles service lists the members of the course at the new URL and at the old one.
     *
     * @param string $dir the directory of the endpoint script.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('endpoint_dir_provider')]
    public function test_memberships_are_served_at_each_url(string $dir): void {
        $this->resetAfterTest();
        $this->ltiendpointdir = $dir;
        $typeid = $this->create_course_and_tool();
        $token = \core_ltix\helper::new_access_token($typeid, [self::NRPS_SCOPE]);

        [$output, $thrown] = $this->call_services_script(
            "/CourseSection/{$this->course->id}/bindings/{$typeid}/memberships",
            self::NRPS_TYPE,
            $token->token,
            ['type_id' => (string) $typeid]
        );

        $this->assertNull($thrown);
        $data = json_decode($output, true);
        $this->assertIsArray($data, "The answer is not JSON: {$output}");
        $this->assertContains((string) $this->student->id, array_column($data['members'], 'user_id'));
    }

    /**
     * A third-party ltiservice plugin is loaded, one notice names it, and the answer stays clean at either URL.
     *
     * @param string $dir the directory of the endpoint script.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('endpoint_dir_provider')]
    public function test_a_third_party_plugin_leaves_the_answer_clean_at_each_url(string $dir): void {
        global $CFG;
        $this->resetAfterTest();
        $this->ltiendpointdir = $dir;
        $CFG->debug = DEBUG_DEVELOPER;
        $CFG->debugdisplay = 1;
        $this->install_legacy_service_plugins(['legacyfixture']);

        [$output, $thrown] = $this->call_services_script('/nothing/here', 'application/json');

        $this->assertNull($thrown);
        $data = json_decode($output, true);
        $this->assertIsArray($data, "The answer is not JSON: {$output}");
        $this->assertSame(400, $data['status']);
        $this->assertStringNotContainsString('legacyfixture', $output);
        $this->assertDebuggingCalled(
            'The plugin ltiservice_legacyfixture is of the ltiservice plugin type, which is deprecated since Moodle 6.0. '
                . 'Move it to the ltixservice plugin type as ltixservice_legacyfixture.',
            DEBUG_DEVELOPER
        );
    }
}
