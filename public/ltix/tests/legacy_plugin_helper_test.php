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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace core_ltix;

use core_ltix\local\legacy_plugin_helper;
use core_ltix\local\ltiservice\service_helper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Tests for the use of ltixsource plugins and the deprecated ltisource plugins.
 *
 * Each test adds fixture plugins to the component cache, so each runs in a separate process.
 *
 * @package    core_ltix
 * @category   test
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(legacy_plugin_helper::class)]
#[CoversClass(helper::class)]
#[CoversClass(service_helper::class)]
final class legacy_plugin_helper_test extends \advanced_testcase {
    /** @var string The error log file used to read the notices. */
    private string $logfile = '';

    /** @var string The error log setting to restore after the test. */
    private string $oldlog = '';

    #[\Override]
    protected function tearDown(): void {
        if ($this->logfile !== '') {
            ini_set('error_log', $this->oldlog);
        }
        parent::tearDown();
    }

    /**
     * Send the error log to a file, so the notices can be read.
     */
    private function start_log(): void {
        $this->logfile = make_request_directory() . '/error.log';
        touch($this->logfile);
        $this->oldlog = (string) ini_get('error_log');
        ini_set('error_log', $this->logfile);
    }

    /**
     * Get what was written to the error log since start_log().
     *
     * @return string
     */
    private function get_log(): string {
        return (string) file_get_contents($this->logfile);
    }

    /**
     * Get the notice text for a plugin of an old type.
     *
     * @param string $identifier The lang string, legacyplugin or legacypluginduplicate.
     * @param string $component The old plugin component.
     * @return string
     */
    private function get_notice(string $identifier, string $component): string {
        return 'Debugging: ' . get_string($identifier, 'core_ltix', (object) [
            'plugin' => $component,
            'newtype' => 'ltixsource',
        ]);
    }

    /**
     * Add the fixture plugins to the component cache.
     *
     * @param bool $new Add the ltixsource plugin.
     * @param bool $old Add the ltisource plugin.
     */
    private function add_fixtures(bool $new, bool $old): void {
        global $CFG;
        $dir = "{$CFG->dirroot}/ltix/tests/fixtures/plugins";
        if ($new) {
            $this->add_mocked_plugin('ltixsource', 'testnew', "{$dir}/ltixsource_testnew");
        }
        if ($old) {
            $this->add_mocked_plugin('ltisource', 'testold', "{$dir}/ltisource_testold");
        }
        legacy_plugin_helper::reset_notified();
    }

    /**
     * Plugins of the new type are used with no notice.
     */
    #[RunInSeparateProcess]
    public function test_get_plugins_new_type_only(): void {
        $this->add_fixtures(true, false);
        $this->start_log();

        $this->assertSame(['ltixsource_testnew'], legacy_plugin_helper::get_plugins('ltixsource', 'ltisource'));
        $this->assertDebuggingNotCalled();
        $this->assertSame('', $this->get_log());
    }

    /**
     * Plugins of the old type come after the new type, and each is named once per request.
     */
    #[RunInSeparateProcess]
    public function test_get_plugins_old_type_is_used_with_notice(): void {
        $this->add_fixtures(true, true);
        $this->start_log();

        $this->assertSame(
            ['ltixsource_testnew', 'ltisource_testold'],
            legacy_plugin_helper::get_plugins('ltixsource', 'ltisource')
        );
        $notice = $this->get_notice('legacyplugin', 'ltisource_testold');
        $this->assertSame(1, substr_count($this->get_log(), $notice));
        $this->assertStringNotContainsString('ltixsource_testnew uses', $this->get_log());

        // A second call in the same request gives no second notice.
        legacy_plugin_helper::get_plugins('ltixsource', 'ltisource');
        $this->assertSame(1, substr_count($this->get_log(), $notice));
        $this->assertDebuggingNotCalled();
    }

    /**
     * The notice is never displayed, so it cannot break a page on a site with debug display on.
     */
    #[RunInSeparateProcess]
    public function test_notice_is_not_displayed_with_debug_display_on(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->add_fixtures(true, true);
        $this->start_log();
        $CFG->debug = DEBUG_DEVELOPER;
        $CFG->debugdisplay = true;

        ob_start();
        legacy_plugin_helper::get_plugins('ltixsource', 'ltisource');
        $output = ob_get_clean();

        $this->assertSame('', $output);
        $this->assertDebuggingNotCalled();
        $this->assertStringContainsString($this->get_notice('legacyplugin', 'ltisource_testold'), $this->get_log());
    }

    /**
     * The notice is not written when debugging is below DEVELOPER.
     */
    #[RunInSeparateProcess]
    public function test_notice_is_not_logged_below_developer_debugging(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->add_fixtures(true, true);
        $this->start_log();
        $CFG->debug = DEBUG_NORMAL;

        legacy_plugin_helper::get_plugins('ltixsource', 'ltisource');

        $this->assertSame('', $this->get_log());
    }

    /**
     * An old plugin with the same name as a new one is skipped.
     */
    #[RunInSeparateProcess]
    public function test_get_plugins_skips_old_plugin_with_same_name(): void {
        global $CFG;
        $this->add_fixtures(true, false);
        $this->add_mocked_plugin('ltisource', 'testnew', "{$CFG->dirroot}/ltix/tests/fixtures/plugins/ltisource_testold");
        legacy_plugin_helper::reset_notified();
        $this->start_log();

        $this->assertSame(['ltixsource_testnew'], legacy_plugin_helper::get_plugins('ltixsource', 'ltisource'));
        $this->assertStringContainsString($this->get_notice('legacypluginduplicate', 'ltisource_testnew'), $this->get_log());
        $this->assertStringContainsString('has taken over its data', $this->get_log());
    }

    /**
     * The add instance hook of the named plugin runs, for either type.
     */
    #[RunInSeparateProcess]
    public function test_call_add_instance_hook(): void {
        $this->resetAfterTest();
        $this->add_fixtures(true, true);
        $this->start_log();

        helper::call_add_instance_hook('testnew');
        $this->assertEquals(1, get_config('ltixsource_testnew', 'hookcalled'));
        $this->assertFalse(get_config('ltisource_testold', 'hookcalled'));

        helper::call_add_instance_hook('testold');
        $this->assertEquals(1, get_config('ltisource_testold', 'hookcalled'));
        $this->assertDebuggingNotCalled();
    }

    /**
     * Launch parameters changed by before_launch of both plugin types are sent in the launch.
     */
    #[RunInSeparateProcess]
    public function test_before_launch_of_both_types_changes_launch_data(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->add_fixtures(true, true);
        $this->start_log();

        $course = $this->getDataGenerator()->create_course();
        $instance = $this->getDataGenerator()->create_module('lti', [
            'course' => $course->id,
            'toolurl' => 'https://example.com/tool',
            'resourcekey' => 'key',
            'password' => 'secret',
        ]);

        [, $params] = helper::get_launch_data($instance);

        $this->assertSame('new', $params['custom_newsource']);
        $this->assertSame('old', $params['custom_oldsource']);
        $this->assertStringContainsString($this->get_notice('legacyplugin', 'ltisource_testold'), $this->get_log());
        $this->assertDebuggingNotCalled();
    }

    /**
     * A message handler of either type handles the message.
     */
    #[RunInSeparateProcess]
    public function test_extend_lti_services_uses_handler_of_either_type(): void {
        $this->resetAfterTest();
        $this->add_fixtures(false, true);
        $this->start_log();

        $data = (object) ['messagetype' => 'fixture_message', 'body' => '<message/>'];
        $this->assertTrue(service_helper::extend_lti_services($data));
        $this->assertEquals(1, get_config('ltisource_testold', 'messagehandled'));
        $this->assertDebuggingNotCalled();
    }

    /**
     * Two handlers for one message type still throw, across both types.
     */
    #[RunInSeparateProcess]
    public function test_extend_lti_services_throws_for_two_handlers(): void {
        $this->add_fixtures(true, true);
        $this->start_log();

        $data = (object) ['messagetype' => 'fixture_message', 'body' => '<message/>'];
        try {
            service_helper::extend_lti_services($data);
            $this->fail('Two handlers for one message type should throw.');
        } catch (\coding_exception $e) {
            $this->assertStringContainsString('More than one', $e->getMessage());
            $this->assertStringContainsString('ltixsource_testnew', $e->getMessage());
            $this->assertStringContainsString('ltisource_testold', $e->getMessage());
        }
        $this->assertDebuggingNotCalled();
    }

    /**
     * A site with the old and new copy of one plugin does not throw for a message type.
     */
    #[RunInSeparateProcess]
    public function test_extend_lti_services_ignores_old_copy_of_new_plugin(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->add_fixtures(true, false);
        $this->add_mocked_plugin('ltisource', 'testnew', "{$CFG->dirroot}/ltix/tests/fixtures/plugins/ltisource_testold");
        $this->start_log();

        $data = (object) ['messagetype' => 'fixture_message', 'body' => '<message/>'];
        $this->assertTrue(service_helper::extend_lti_services($data));
        $this->assertEquals(1, get_config('ltixsource_testnew', 'messagehandled'));
        $this->assertDebuggingNotCalled();
    }
}
