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

namespace core_ltix;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fixtures/legacy_service_plugins_trait.php');

/**
 * Tests that services of the old ltiservice plugin type are still read, and reported to developers.
 *
 * @package    core_ltix
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversMethod(helper::class, 'get_services')]
#[\PHPUnit\Framework\Attributes\CoversMethod(helper::class, 'get_service_by_name')]
#[\PHPUnit\Framework\Attributes\CoversMethod(helper::class, 'notify_legacy_service_plugin')]
final class legacy_service_plugins_test extends \advanced_testcase {
    use \core_ltix\tests\legacy_service_plugins_trait;

    #[\Override]
    protected function tearDown(): void {
        $this->restore_legacy_service_plugins();
        parent::tearDown();
    }

    /**
     * The ids of the services, in order.
     *
     * @return string[]
     */
    private function service_classes(): array {
        return array_map('get_class', helper::get_services());
    }

    /**
     * A third-party ltiservice plugin is loaded, and one notice names it and the new type.
     */
    public function test_a_third_party_ltiservice_plugin_is_loaded_with_one_notice(): void {
        $this->resetAfterTest();
        $this->install_legacy_service_plugins(['legacyfixture']);

        $classes = $this->service_classes();
        $this->assertContains(\ltiservice_legacyfixture\local\service\legacyfixture::class, $classes);
        $this->assertDebuggingCalled(
            'The plugin ltiservice_legacyfixture is of the ltiservice plugin type, which is deprecated since Moodle 6.0. '
                . 'Move it to the ltixservice plugin type as ltixservice_legacyfixture.',
            DEBUG_DEVELOPER
        );

        // The notice is raised once for the plugin in a request.
        helper::get_services();
        helper::get_service_by_name('legacyfixture');
        $this->assertDebuggingNotCalled();
    }

    /**
     * Looking a third-party ltiservice plugin up by name gives the same notice.
     */
    public function test_a_lookup_by_name_reports_a_third_party_ltiservice_plugin(): void {
        $this->resetAfterTest();
        $this->install_legacy_service_plugins(['legacyfixture']);

        $service = helper::get_service_by_name('legacyfixture');
        $this->assertInstanceOf(\ltiservice_legacyfixture\local\service\legacyfixture::class, $service);
        $this->assertDebuggingCalled(null, DEBUG_DEVELOPER);
    }

    /**
     * A plugin with the same name in both types uses the new one, once, and the notice says the old copy can be uninstalled.
     */
    public function test_a_plugin_in_both_types_uses_the_new_one(): void {
        $this->resetAfterTest();
        $this->install_legacy_service_plugins(['profile']);

        $classes = $this->service_classes();
        $this->assertCount(1, array_filter($classes, fn($class) => str_ends_with($class, '\\local\\service\\profile')));
        $this->assertContains(\ltixservice_profile\local\service\profile::class, $classes);
        $this->assertNotContains(\ltiservice_profile\local\service\profile::class, $classes);
        $this->assertDebuggingCalled(
            'The plugin ltiservice_profile is of the ltiservice plugin type, which is deprecated since Moodle 6.0. '
                . 'Move it to the ltixservice plugin type as ltixservice_profile. '
                . 'The installed ltixservice_profile plugin is used instead, so ltiservice_profile can be uninstalled.',
            DEBUG_DEVELOPER
        );

        // The lookup by name agrees with the list.
        $this->assertInstanceOf(\ltixservice_profile\local\service\profile::class, helper::get_service_by_name('profile'));
        $this->assertDebuggingNotCalled();
    }

    /**
     * Without a third-party plugin, and for gradebookservices, which moves in a later step, nothing is reported.
     */
    public function test_the_standard_services_raise_no_notice(): void {
        $this->resetAfterTest();
        $this->reset_legacy_service_notices();

        $classes = $this->service_classes();
        $this->assertContains(\ltiservice_gradebookservices\local\service\gradebookservices::class, $classes);
        $this->assertContains(\ltixservice_memberships\local\service\memberships::class, $classes);
        $this->assertInstanceOf(
            \ltiservice_gradebookservices\local\service\gradebookservices::class,
            helper::get_service_by_name('gradebookservices')
        );
        $this->assertDebuggingNotCalled();
    }
}
