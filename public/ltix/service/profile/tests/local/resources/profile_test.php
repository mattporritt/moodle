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

namespace ltixservice_profile\local\resources;

use ltixservice_profile\local\service\profile as profileservice;

/**
 * Tests for the tool consumer profile resource.
 *
 * @package    ltixservice_profile
 * @category   test
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(profile::class)]
final class profile_test extends \advanced_testcase {
    #[\Override]
    protected function tearDown(): void {
        unset($_SERVER['PATH_INFO'], $_SERVER['REQUEST_METHOD']);
        parent::tearDown();
    }

    /**
     * Run the profile resource for a tool proxy and return the decoded profile.
     *
     * @return \stdClass The consumer profile.
     */
    private function get_profile(): \stdClass {
        global $CFG, $DB, $SITE;
        require_once($CFG->dirroot . '/mod/lti/locallib.php');

        // The profile strips tags from the site summary, which is null for a new test site.
        $SITE->summary = '';

        $guid = 'profile-test-guid';
        $DB->insert_record('lti_tool_proxies', (object) [
            'name' => 'Test proxy',
            'state' => \core_ltix\constants::LTI_TOOL_PROXY_STATE_ACCEPTED,
            'guid' => $guid,
            'capabilityoffered' => '',
            'serviceoffered' => '',
            'createdby' => get_admin()->id,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['PATH_INFO'] = "/profile/{$guid}";
        $_GET['lti_version'] = \core_ltix\local\ltiservice\service_base::LTI_VERSION2P0;

        $response = new \core_ltix\local\ltiservice\response();
        (new profile(new profileservice()))->execute($response);

        unset($_GET['lti_version']);
        return json_decode($response->get_body());
    }

    /**
     * Without any institution name setting the site name is used.
     */
    public function test_profile_without_institution_name(): void {
        $this->resetAfterTest();

        $profile = $this->get_profile();

        $this->assertEquals(
            get_site()->fullname,
            $profile->product_instance->service_owner->service_owner_name->default_value
        );
        $this->assertDebuggingNotCalled();
    }

    /**
     * The ltix_institution_name setting is used without a deprecation notice.
     */
    public function test_profile_with_ltix_institution_name(): void {
        $this->resetAfterTest();
        set_config('ltix_institution_name', 'New Institution');

        $profile = $this->get_profile();

        $this->assertEquals(
            'New Institution',
            $profile->product_instance->service_owner->service_owner_name->default_value
        );
        $this->assertDebuggingNotCalled();
    }

    /**
     * The old mod_lti_institution_name setting still works, but raises a deprecation notice.
     */
    public function test_profile_with_deprecated_institution_name(): void {
        $this->resetAfterTest();
        set_config('mod_lti_institution_name', 'Old Institution');

        $profile = $this->get_profile();

        $this->assertEquals(
            'Old Institution',
            $profile->product_instance->service_owner->service_owner_name->default_value
        );
        $this->assertDebuggingCalled(
            'mod_lti_institution_name is deprecated. Please use ltix_institution_name instead.'
        );
    }

    /**
     * When both settings are present the new name wins and no deprecation notice is raised.
     */
    public function test_profile_ltix_institution_name_takes_precedence(): void {
        $this->resetAfterTest();
        set_config('ltix_institution_name', 'New Institution');
        set_config('mod_lti_institution_name', 'Old Institution');

        $profile = $this->get_profile();

        $this->assertEquals(
            'New Institution',
            $profile->product_instance->service_owner->service_owner_name->default_value
        );
        $this->assertDebuggingNotCalled();
    }
}
