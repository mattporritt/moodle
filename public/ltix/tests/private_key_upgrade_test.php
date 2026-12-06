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

use core_ltix\local\upgrade_helper;

/**
 * Tests for the upgrade code that moves the LTI platform private key to core_ltix.
 *
 * @package    core_ltix
 * @category   test
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(upgrade_helper::class)]
final class private_key_upgrade_test extends \advanced_testcase {
    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        unset_config('kid', 'core_ltix');
        unset_config('privatekey', 'core_ltix');
        unset_config('kid', 'mod_lti');
        unset_config('privatekey', 'mod_lti');
    }

    /**
     * An existing mod_lti key is moved to core_ltix unchanged, and removed from mod_lti.
     */
    public function test_existing_key_is_moved_not_regenerated(): void {
        set_config('kid', 'kid-from-mod-lti', 'mod_lti');
        set_config('privatekey', 'key-from-mod-lti', 'mod_lti');

        $this->assertSame('', upgrade_helper::move_private_key());

        $this->assertSame('kid-from-mod-lti', get_config('core_ltix', 'kid'));
        $this->assertSame('key-from-mod-lti', get_config('core_ltix', 'privatekey'));
        $this->assertFalse(get_config('mod_lti', 'kid'));
        $this->assertFalse(get_config('mod_lti', 'privatekey'));
    }

    /**
     * A key that core_ltix already holds is kept, and the old mod_lti values are removed.
     */
    public function test_existing_core_key_is_kept(): void {
        set_config('kid', 'core-kid', 'core_ltix');
        set_config('privatekey', 'core-key', 'core_ltix');
        set_config('kid', 'old-kid', 'mod_lti');
        set_config('privatekey', 'old-key', 'mod_lti');

        $this->assertSame('', upgrade_helper::move_private_key());

        $this->assertSame('core-kid', get_config('core_ltix', 'kid'));
        $this->assertSame('core-key', get_config('core_ltix', 'privatekey'));
        $this->assertFalse(get_config('mod_lti', 'kid'));
        $this->assertFalse(get_config('mod_lti', 'privatekey'));
    }

    /**
     * A site with no key gets one in core_ltix.
     */
    public function test_key_is_created_when_the_site_has_none(): void {
        $warning = upgrade_helper::move_private_key();
        if ($warning !== '') {
            $this->markTestSkipped('OpenSSL cannot generate a key in this environment.');
        }

        $this->assertNotEmpty(get_config('core_ltix', 'kid'));
        $this->assertStringContainsString('PRIVATE KEY', get_config('core_ltix', 'privatekey'));
        $this->assertFalse(get_config('mod_lti', 'privatekey'));
    }

    /**
     * Running the step again changes nothing.
     */
    public function test_move_is_safe_to_run_twice(): void {
        set_config('kid', 'kid-from-mod-lti', 'mod_lti');
        set_config('privatekey', 'key-from-mod-lti', 'mod_lti');

        upgrade_helper::move_private_key();
        upgrade_helper::move_private_key();

        $this->assertSame('kid-from-mod-lti', get_config('core_ltix', 'kid'));
        $this->assertSame('key-from-mod-lti', get_config('core_ltix', 'privatekey'));
    }

    /**
     * The key set published at certs.php is built from the moved key, so its key id does not change.
     */
    public function test_published_key_set_uses_the_moved_key(): void {
        $this->skip_if_no_openssl();
        $config = ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        openssl_pkey_export(openssl_pkey_new($config), $pem);
        set_config('kid', 'published-kid', 'mod_lti');
        set_config('privatekey', $pem, 'mod_lti');

        upgrade_helper::move_private_key();

        $jwks = \core_ltix\local\ltiopenid\jwks_helper::get_jwks();
        $this->assertSame('published-kid', $jwks['keys'][0]['kid']);
        $this->assertSame('published-kid', \core_ltix\local\ltiopenid\jwks_helper::get_private_key()['kid']);
    }

    /**
     * The core upgrade step calls the helper and sets its own savepoint.
     */
    public function test_core_upgrade_step_is_wired_to_the_helper(): void {
        global $CFG;
        $upgrade = file_get_contents($CFG->dirroot . '/lib/db/upgrade.php');
        $version = '2026120300.02';

        $this->assertMatchesRegularExpression(
            '/if \(\$oldversion < ' . preg_quote($version, '/') . '\) \{.*?upgrade_helper::move_private_key\(\).*?'
                . 'upgrade_main_savepoint\(true, ' . preg_quote($version, '/') . '\);/s',
            $upgrade
        );
    }

    /**
     * Skip the test when OpenSSL cannot create a key.
     */
    private function skip_if_no_openssl(): void {
        if (!function_exists('openssl_pkey_new') || !openssl_pkey_new(['private_key_bits' => 2048])) {
            $this->markTestSkipped('OpenSSL cannot generate a key in this environment.');
        }
    }
}
