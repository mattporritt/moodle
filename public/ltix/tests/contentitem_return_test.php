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

use core\context;
use core\exception\moodle_exception;
use core\exception\required_capability_exception;
use core\tests\fake_plugins_test_trait;
use core_ltix\local\placement\content_item_selection;
use core_ltix\local\placement\placements_manager;

/**
 * Tests for the deep linking return page, ltix/contentitem_return.php.
 *
 * The page is run in process, as the current user, with a response that the tool signed.
 *
 * @package   core_ltix
 * @category  test
 * @copyright 2026 Matt Porritt <matt.porritt@moodle.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(content_item_selection::class)]
final class contentitem_return_test extends \advanced_testcase {
    use fake_plugins_test_trait;

    /** @var string The tool's private key, as a PEM. */
    private string $toolprivatekey;

    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var context The course context. */
    private context $context;

    /** @var int The tool. */
    private int $typeid;

    /**
     * Create a course and an LTI 1.3 tool that can sign deep linking responses.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $privatekey);
        $this->toolprivatekey = $privatekey;

        $this->course = $this->getDataGenerator()->create_course();
        $this->context = \core\context\course::instance($this->course->id);
        $this->typeid = $this->getDataGenerator()->get_plugin_generator('core_ltix')->create_tool_types([
            'name' => 'Deep linking tool',
            'baseurl' => 'https://tool.example.com/launch',
            'state' => constants::LTI_TOOL_STATE_CONFIGURED,
            'lti_ltiversion' => constants::LTI_VERSION_1P3,
            'lti_clientid' => 'dl-client',
            'lti_initiatelogin' => 'https://tool.example.com/login',
            'lti_redirectionuris' => 'https://tool.example.com/redirect',
            'lti_keytype' => constants::LTI_RSA_KEY,
            'lti_publickey' => openssl_pkey_get_details($key)['key'],
            'lti_contentitem' => 1,
        ]);
    }

    /**
     * Start a selection as the current user.
     *
     * @param context|null $context the context, or null for the course.
     * @param string $placementtype the placement type string.
     * @return array the parameters of the return URL.
     */
    private function start_selection(?context $context = null, string $placementtype = 'mod_lti:activityplacement'): array {
        return content_item_selection::start($this->typeid, $context ?? $this->context, $placementtype)
            ->get_return_url()
            ->params();
    }

    /**
     * Run the return page as the current user, with a resource link that the tool signed.
     *
     * @param array $params the parameters of the return URL.
     * @param array|null $contentitems the content items, or null for a single resource link.
     * @param array $claims any other claims of the response.
     * @return array [what the page handed to the form or null, what it threw or null, the JSON it was handed as or null]
     */
    private function post_response(array $params, ?array $contentitems = null, array $claims = []): array {
        global $CFG, $SESSION, $USER, $DB, $PAGE, $OUTPUT;

        $prefix = 'https://purl.imsglobal.org/spec/lti';
        $jwt = \Firebase\JWT\JWT::encode([
            'iss' => 'dl-client',
            'aud' => $CFG->wwwroot,
            'iat' => time(),
            'exp' => time() + 60,
            'nonce' => 'response-nonce',
            "$prefix/claim/message_type" => 'LtiDeepLinkingResponse',
            "$prefix/claim/version" => constants::LTI_VERSION_1P3,
            "$prefix/claim/deployment_id" => (string) $this->typeid,
            "$prefix-dl/claim/content_items" => $contentitems ?? [
                ['type' => 'ltiResourceLink', 'title' => 'Chosen quiz', 'url' => 'https://tool.example.com/quiz/42'],
            ],
        ] + $claims, $this->toolprivatekey, 'RS256', 'tool-key');

        $_GET = $params;
        $_POST = ['JWT' => $jwt];
        $_REQUEST = $_GET + $_POST;
        $thrown = null;
        ob_start();
        try {
            include("{$CFG->dirroot}/ltix/contentitem_return.php");
        } catch (\Throwable $e) {
            $thrown = $e;
        }
        $output = ob_get_clean();
        $_GET = $_POST = $_REQUEST = [];

        $json = null;
        if (!$thrown && preg_match('/ data-returndata="([^"]*)"/', $output, $matches)) {
            $json = htmlspecialchars_decode($matches[1], ENT_QUOTES);
        }
        return [$json === null ? null : json_decode($json, true), $thrown, $json];
    }

    /**
     * Log in as an editing teacher of the course who may not have a capability.
     *
     * @param string|null $prohibited the capability to prohibit, if any.
     */
    private function set_teacher(?string $prohibited = null): void {
        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        if ($prohibited) {
            $roleid = $this->getDataGenerator()->create_role();
            assign_capability($prohibited, CAP_PROHIBIT, $roleid, $this->context->id, true);
            $this->getDataGenerator()->role_assign($roleid, $teacher->id, $this->context->id);
        }
        $this->setUser($teacher);
    }

    /**
     * A teacher who may add activities and course tools gets the chosen content back.
     */
    public function test_allowed_teacher_gets_the_content(): void {
        $this->set_teacher();

        [$returned, $thrown] = $this->post_response($this->start_selection());

        $this->assertNull($thrown, (string) $thrown?->getMessage());
        $this->assertSame('Chosen quiz', $returned['name']);
    }

    /**
     * Several items are more data than js_call_amd() accepts as arguments, and come back unchanged with no debugging notice.
     */
    public function test_several_items_come_back(): void {
        $this->set_teacher();
        $text = str_repeat('"Quotes" & <b>tags</b> </script> ', 40);

        [$returned, $thrown] = $this->post_response($this->start_selection(), [
            ['type' => 'ltiResourceLink', 'title' => 'Chapter 1', 'text' => $text, 'url' => 'https://tool.example.com/1'],
            ['type' => 'ltiResourceLink', 'title' => 'Chapter 2', 'text' => $text, 'url' => 'https://tool.example.com/2'],
        ]);

        $this->assertNull($thrown, (string) $thrown?->getMessage());
        $this->assertSame(['Chapter 1', 'Chapter 2'], array_column($returned['multiple'], 'name'));
        $this->assertSame($text, $returned['multiple'][1]['introeditor']['text']);
        $this->assertDebuggingNotCalled();
    }

    /**
     * Each response leads to one message, of the right type.
     *
     * The page has no HTML output in this test, so Behat covers that the message reaches the page that started the selection.
     *
     * @param array $claims the other claims of the response.
     * @param string $type the type of the expected notification.
     * @param string|null $message the expected message, or null for the default success message.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('message_provider')]
    public function test_message_is_left_for_the_opener(array $claims, string $type, ?string $message): void {
        $this->set_teacher();

        [, $thrown] = $this->post_response($this->start_selection(), claims: $claims);

        $this->assertNull($thrown, (string) $thrown?->getMessage());
        $notifications = \core\notification::fetch();
        $this->assertCount(1, $notifications);
        $this->assertSame($type, $notifications[0]->get_message_type());
        $this->assertSame(
            $message ?? get_string('successfullyfetchedtoolconfigurationfromcontent', 'core_ltix'),
            $notifications[0]->get_message(),
        );
    }

    /**
     * Responses, and the message that each leads to.
     *
     * @return array
     */
    public static function message_provider(): array {
        $claim = 'https://purl.imsglobal.org/spec/lti-dl/claim';
        return [
            'Success' => [[], \core\notification::SUCCESS, null],
            'Success with a message from the tool' => [["$claim/msg" => 'All done'], \core\notification::SUCCESS, 'All done'],
            'Error from the tool' => [["$claim/errormsg" => 'It broke'], \core\notification::ERROR, 'It broke'],
        ];
    }

    /**
     * A response with no content items hands nothing to the form.
     */
    public function test_no_items_come_back_as_nothing(): void {
        $this->set_teacher();

        [$returned, $thrown] = $this->post_response($this->start_selection(), []);

        $this->assertNull($thrown, (string) $thrown?->getMessage());
        $this->assertNull($returned);
    }

    /**
     * A placement with no formatter gets a list of the content items, in the LTI 1.1 format.
     */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    public function test_placement_without_a_formatter_gets_the_items(): void {
        global $CFG;

        $this->add_full_mocked_plugintype('fake', 'public/lib/tests/fixtures/fakeplugins/fake');
        $this->add_mocked_plugin('fake', 'fullfeatured', "{$CFG->dirroot}/lib/tests/fixtures/fakeplugins/fake/fullfeatured");
        placements_manager::update_placement_types('fake_fullfeatured');
        $this->set_teacher();

        [$returned, $thrown, $json] = $this->post_response(
            $this->start_selection(placementtype: 'fake_fullfeatured:myfirstplacementtype'),
            [
                ['type' => 'ltiResourceLink', 'title' => 'Chapter 1', 'url' => 'https://tool.example.com/1'],
                ['type' => 'ltiResourceLink', 'title' => 'Chapter 2', 'url' => 'https://tool.example.com/2'],
            ],
        );

        $this->assertNull($thrown, (string) $thrown?->getMessage());
        // A JSON list, not an object with numbered properties. Only decoding to objects tells them apart.
        $this->assertIsArray(json_decode($json)->items);
        $this->assertSame(['Chapter 1', 'Chapter 2'], array_column($returned['items'], 'title'));
        $this->assertSame('LtiLinkItem', $returned['items'][0]['@type']);
        $this->assertSame('https://tool.example.com/1', $returned['items'][0]['url']);
        $this->assertArrayNotHasKey('name', $returned['items'][0]);
        // The fixture also registers two invalid placement types, which are reported each time its placement types are loaded.
        $this->assertDebuggingCalledCount(4);
    }

    /**
     * Content can be returned once for a selection.
     */
    public function test_content_is_returned_once(): void {
        global $PAGE;

        $this->set_teacher();
        $params = $this->start_selection();

        [$returned] = $this->post_response($params);
        $this->assertSame('Chosen quiz', $returned['name']);

        // The page has been printed, so start the next request from a clean one.
        $PAGE = new \moodle_page();
        [$returned, $thrown] = $this->post_response($params);
        $this->assertInstanceOf(moodle_exception::class, $thrown);
        $this->assertSame('invalidrequest', $thrown->errorcode);
        $this->assertNull($returned);
    }

    /**
     * A student cannot return content, even with a response the tool signed.
     */
    public function test_student_is_refused(): void {
        $this->setUser($this->getDataGenerator()->create_and_enrol($this->course, 'student'));

        [$returned, $thrown] = $this->post_response($this->start_selection());

        $this->assertInstanceOf(required_capability_exception::class, $thrown);
        $this->assertSame(get_capability_string('moodle/course:manageactivities'), $thrown->a);
        $this->assertNull($returned);
    }

    /**
     * A teacher without the capability of the activity placement is refused.
     */
    public function test_teacher_without_the_placement_capability_is_refused(): void {
        $this->set_teacher('moodle/ltix:addcoursetool');
        $this->assertTrue(has_capability('moodle/course:manageactivities', $this->context));

        [$returned, $thrown] = $this->post_response($this->start_selection());

        $this->assertInstanceOf(required_capability_exception::class, $thrown);
        $this->assertSame(get_capability_string('moodle/ltix:addcoursetool'), $thrown->a);
        $this->assertNull($returned);
    }

    /**
     * A context with no course is refused, even for an administrator.
     */
    public function test_context_without_a_course_is_refused(): void {
        $this->setAdminUser();

        [$returned, $thrown] = $this->post_response($this->start_selection(\core\context\system::instance()));

        $this->assertInstanceOf(moodle_exception::class, $thrown);
        $this->assertSame('invalidcontext', $thrown->errorcode);
        $this->assertNull($returned);
    }

    /**
     * Content is refused when the user did not start the selection, or the URL names another course than it was started for.
     */
    public function test_selection_which_was_not_started_is_refused(): void {
        $this->setAdminUser();
        $othercourse = $this->getDataGenerator()->create_course();
        $params = $this->start_selection();

        $changes = [
            ['selection' => 'unknown'],
            ['contextid' => \core\context\course::instance($othercourse->id)->id],
        ];
        foreach ($changes as $change) {
            [$returned, $thrown] = $this->post_response($change + $params);

            $this->assertInstanceOf(moodle_exception::class, $thrown);
            $this->assertSame('invalidrequest', $thrown->errorcode);
            $this->assertNull($returned);
        }
    }
}
