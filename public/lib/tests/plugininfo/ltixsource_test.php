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

namespace core\plugininfo;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Tests for the ltixsource plugin info.
 *
 * @package    core_ltix
 * @category   test
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(ltixsource::class)]
final class ltixsource_test extends \advanced_testcase {
    /**
     * Install the fixture plugin in the component cache and the plugin manager.
     *
     * @return ltixsource
     */
    private function install_fixture(): ltixsource {
        global $CFG;
        require_once("{$CFG->libdir}/adminlib.php");
        $this->resetAfterTest();
        $dir = "{$CFG->dirroot}/ltix/tests/fixtures/plugins/ltixsource_testnew";
        $this->add_mocked_plugin('ltixsource', 'testnew', $dir);

        $plugin = new \stdClass();
        require("{$dir}/version.php");
        set_config('version', $plugin->version, 'ltixsource_testnew');
        \core_plugin_manager::reset_caches();

        $info = \core_plugin_manager::instance()->get_plugin_info('ltixsource_testnew');
        $this->assertInstanceOf(ltixsource::class, $info);
        return $info;
    }

    /**
     * An admin gets the settings page of an ltixsource plugin.
     */
    #[RunInSeparateProcess]
    public function test_load_settings_adds_settings_page_for_admin(): void {
        $info = $this->install_fixture();
        $root = new \admin_root(true);

        $info->load_settings($root, 'root', true);

        $page = $root->locate('ltixsourcesettingtestnew');
        $this->assertInstanceOf(\admin_settingpage::class, $page);
    }

    /**
     * A user without moodle/site:config does not get the settings page.
     */
    #[RunInSeparateProcess]
    public function test_load_settings_adds_nothing_without_site_config(): void {
        $info = $this->install_fixture();
        $root = new \admin_root(true);

        $info->load_settings($root, 'root', false);

        $this->assertNull($root->locate('ltixsourcesettingtestnew'));
    }

    /**
     * The settings page is part of the admin tree for an admin, through the External tool settings.
     */
    #[RunInSeparateProcess]
    public function test_settings_page_is_in_the_admin_tree(): void {
        $this->install_fixture();
        $this->setAdminUser();

        $root = \admin_get_root(true, false);

        $this->assertNotNull($root->locate('ltixsourcesettingtestnew'));
    }
}
