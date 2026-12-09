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

namespace core_ltix\check;

use core\check\result;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Tests for the deprecated LTI plugins check.
 *
 * @package    core_ltix
 * @category   test
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(legacy_plugins::class)]
final class legacy_plugins_test extends \advanced_testcase {
    /**
     * With no plugin of a deprecated type the check is OK.
     */
    public function test_ok_without_legacy_plugins(): void {
        $result = (new legacy_plugins())->get_result();

        $this->assertSame(result::OK, $result->get_status());
    }

    /**
     * An installed plugin of a deprecated type gives a warning that names it.
     */
    #[RunInSeparateProcess]
    public function test_warning_names_legacy_plugin(): void {
        global $CFG;
        $this->add_mocked_plugin('ltisource', 'testold', "{$CFG->dirroot}/ltix/tests/fixtures/plugins/ltisource_testold");

        $result = (new legacy_plugins())->get_result();

        $this->assertSame(result::WARNING, $result->get_status());
        $this->assertStringContainsString('ltisource_testold', $result->get_details());
    }

    /**
     * The warning uses the singular for one plugin and the plural for more than one.
     */
    #[RunInSeparateProcess]
    public function test_warning_summary_is_singular_or_plural(): void {
        global $CFG;
        $dir = "{$CFG->dirroot}/ltix/tests/fixtures/plugins/ltisource_testold";
        $this->add_mocked_plugin('ltisource', 'testold', $dir);

        $result = (new legacy_plugins())->get_result();
        $this->assertSame(get_string('checklegacyplugins_warning', 'core_ltix', 1), $result->get_summary());
        $this->assertStringContainsString('1 plugin uses', $result->get_summary());

        $this->add_mocked_plugin('ltisource', 'testtwo', $dir);
        $result = (new legacy_plugins())->get_result();
        $this->assertSame(get_string('checklegacyplugins_warning_plural', 'core_ltix', 2), $result->get_summary());
        $this->assertStringContainsString('2 plugins use', $result->get_summary());
    }

    /**
     * The details do not tell admins to uninstall a plugin before its data has been migrated.
     */
    #[RunInSeparateProcess]
    public function test_details_warn_about_data_before_uninstall(): void {
        global $CFG;
        $this->add_mocked_plugin('ltisource', 'testold', "{$CFG->dirroot}/ltix/tests/fixtures/plugins/ltisource_testold");

        $details = (new legacy_plugins())->get_result()->get_details();

        $this->assertStringContainsString('has taken over its data', $details);
        $this->assertStringNotContainsString('or uninstall the plugin', $details);
    }

    /**
     * The check is listed on the status report.
     */
    public function test_check_is_in_status_checks(): void {
        $classes = array_map('get_class', \core\check\manager::get_checks('status'));

        $this->assertContains(legacy_plugins::class, $classes);
    }
}
