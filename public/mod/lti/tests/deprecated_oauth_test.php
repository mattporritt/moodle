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

use PHPUnit\Framework\Attributes\DataProvider;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/mod/lti/locallib.php');
require_once($CFG->dirroot . '/mod/lti/upgradelib.php');

/**
 * Tests that the mod_lti names replaced by core_ltix still work and are flagged as deprecated.
 *
 * @package    mod_lti
 * @category   test
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class deprecated_oauth_test extends \advanced_testcase {
    /**
     * Every function replaced by core_ltix::oauth_helper carries the deprecated attribute, since 6.0.
     *
     * @param string $name The function name.
     */
    #[DataProvider('deprecated_function_provider')]
    public function test_function_is_deprecated_since_6_0(string $name): void {
        $deprecation = \core\deprecation::from($name);

        $this->assertNotNull($deprecation, "$name has no deprecated attribute");
        $this->assertSame('6.0', $deprecation->since);
    }

    /**
     * The deprecated function names.
     *
     * @return array
     */
    public static function deprecated_function_provider(): array {
        $names = [
            'lti_get_jwt_message_type_mapping',
            'lti_get_jwt_claim_mapping',
            'lti_verify_oauth_signature',
            'lti_verify_with_keyset',
            'lti_verify_jwt_signature',
            'lti_sign_parameters',
            'lti_sign_jwt',
            'lti_convert_from_jwt',
            'mod_lti_verify_private_key',
        ];
        return array_combine($names, array_map(fn($name) => [$name], $names));
    }

    /**
     * The mapping functions return what core_ltix returns.
     */
    public function test_mappings_match_core_ltix(): void {
        $this->assertSame(\core_ltix\oauth_helper::get_jwt_message_type_mapping(), lti_get_jwt_message_type_mapping());
        $this->assertDebuggingCalled();
        $this->assertSame(\core_ltix\oauth_helper::get_jwt_claim_mapping(), lti_get_jwt_claim_mapping());
        $this->assertDebuggingCalled();
    }

    /**
     * Signing with the old functions produces signed parameters and a JWT, as core_ltix does.
     */
    public function test_signing_functions_still_sign(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $typeid = $this->getDataGenerator()->get_plugin_generator('mod_lti')->create_tool_types([
            'name' => 'Deprecated wrapper tool',
            'baseurl' => 'https://example.com/tool',
            'ltiversion' => \core_ltix\constants::LTI_VERSION_1P3,
            'clientid' => 'clientid',
            'publickeyset' => 'https://example.com/keys',
            'initiatelogin' => 'https://example.com/login',
            'redirectionuris' => 'https://example.com/redirect',
        ]);

        $signed = lti_sign_parameters(['a' => 'b'], 'https://example.com/tool', 'POST', 'key', 'secret');
        $this->assertDebuggingCalled();
        $this->assertSame('b', $signed['a']);
        $this->assertArrayHasKey('oauth_signature', $signed);
        $this->assertSame('HMAC-SHA1', $signed['oauth_signature_method']);

        $jwt = lti_sign_jwt(
            ['lti_message_type' => 'basic-lti-launch-request'],
            'https://example.com/tool',
            'clientid',
            $typeid,
            'nonce',
        );
        $this->assertDebuggingCalled();
        $this->assertArrayHasKey('id_token', $jwt);
    }

    /**
     * The verify and convert functions raise the same exception as core_ltix, and report the deprecation first.
     */
    public function test_verification_functions_still_verify(): void {
        $calls = [
            'lti_verify_oauth_signature' => fn() => lti_verify_oauth_signature(0, 'key'),
            'lti_verify_jwt_signature' => fn() => lti_verify_jwt_signature(0, 'key', 'jwt'),
        ];
        foreach ($calls as $name => $call) {
            try {
                $call();
                $this->fail("$name did not throw");
            } catch (\moodle_exception $e) {
                $this->assertSame('errortooltypenotfound', $e->errorcode, $name);
            }
            $this->assertDebuggingCalled();
        }
    }

    /**
     * The convert function returns what core_ltix returns.
     */
    public function test_convert_from_jwt_matches_core_ltix(): void {
        $this->assertSame(\core_ltix\oauth_helper::convert_from_jwt(0, 'jwt'), lti_convert_from_jwt(0, 'jwt'));
        $this->assertDebuggingCalled();
    }

    /**
     * The private key function still checks for a key, and creates one if there is none.
     */
    public function test_verify_private_key_still_works(): void {
        $this->resetAfterTest();

        $this->assertSame('', mod_lti_verify_private_key());
        $this->assertDebuggingCalled();
        $this->assertNotEmpty(get_config('core_ltix', 'privatekey'));
    }

    /**
     * The mod_lti jwks_helper class still returns the key set of core_ltix.
     */
    public function test_jwks_helper_class_still_works(): void {
        $this->assertSame(
            \core_ltix\local\ltiopenid\jwks_helper::get_jwks(),
            \mod_lti\local\ltiopenid\jwks_helper::get_jwks()
        );
        $this->assertDebuggingCalled();
    }

    /**
     * The mod_lti registration_helper class still creates client ids.
     */
    public function test_registration_helper_class_still_works(): void {
        $this->assertNotEmpty(\mod_lti\local\ltiopenid\registration_helper::get()->new_clientid());
        $this->assertDebuggingCalled();
    }

    /**
     * The moved task and exception classes are still found under their old names.
     */
    public function test_moved_classes_are_found_under_their_old_names(): void {
        $this->assertSame(
            \core_ltix\task\clean_access_tokens::class,
            (new \ReflectionClass('mod_lti\task\clean_access_tokens'))->getName()
        );
        $this->assertSame(
            \core_ltix\local\ltiopenid\registration_exception::class,
            (new \ReflectionClass('mod_lti\local\ltiopenid\registration_exception'))->getName()
        );
        $this->assertInstanceOf(
            \core_ltix\local\ltiopenid\registration_exception::class,
            new \mod_lti\local\ltiopenid\registration_exception('message', 400)
        );
        // The autoloader reports each renamed class the first time it is used.
        $this->assertDebuggingCalledCount(2);
    }

    /**
     * The old OAuth class names are found after including locallib.php, and are the core_ltix classes.
     */
    public function test_old_oauth_class_names_are_aliases(): void {
        foreach (['OAuthConsumer', 'OAuthRequest', 'OAuthServer', 'OAuthUtil', 'TrivialOAuthDataStore'] as $class) {
            $old = "moodle\\mod\\lti\\$class";
            $this->assertTrue(class_exists($old), $old);
            $this->assertSame("core_ltix\\$class", (new \ReflectionClass($old))->getName());
        }
    }

    /**
     * The old include files report the deprecation and still load the OAuth classes.
     */
    public function test_old_include_files_still_load(): void {
        global $CFG;

        foreach (['OAuth.php', 'TrivialStore.php'] as $file) {
            include($CFG->dirroot . '/mod/lti/' . $file);
            $this->assertDebuggingCalled(null, DEBUG_DEVELOPER);
        }
        $this->assertTrue(class_exists('moodle\\mod\\lti\\OAuthConsumer'));

        // The file declares functions, so it can only be included once in a process.
        if (!function_exists('moodle\\mod\\lti\\get_oauth_key_from_headers')) {
            include($CFG->dirroot . '/mod/lti/OAuthBody.php');
            $this->assertDebuggingCalled(null, DEBUG_DEVELOPER);
        }
        $this->assertFalse(\moodle\mod\lti\get_oauth_key_from_headers());
        $this->assertDebuggingCalled();
    }

    /**
     * The alias include must not overwrite variables of the including scope.
     *
     * Backup includes subplugin files inside a method that uses $classname.
     */
    public function test_alias_include_keeps_caller_variables(): void {
        global $CFG;
        $classname = 'backup_example_subplugin';
        include($CFG->dirroot . '/mod/lti/oauth_aliases.php');
        $this->assertSame('backup_example_subplugin', $classname);
    }
}
