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

namespace mod_lti\lti\placement\contentitemformatter\form;

use core_ltix\constants;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for turning content items into activity form data.
 *
 * @package    mod_lti
 * @copyright  2025 Mihail Geshoski <mihail@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(content_item_to_form_formatter::class)]
final class content_item_to_form_formatter_test extends \advanced_testcase {
    /**
     * Content items are turned into the form data of one or several activities.
     *
     * @param array $contentitems the content items the tool returned.
     * @param array $toolconfig the tool to create.
     * @param object|null $expected the form data, without the "Content selected" indicator, which every item has.
     */
    #[DataProvider('format_provider')]
    public function test_format(array $contentitems, array $toolconfig, ?object $expected): void {
        global $OUTPUT;

        $this->resetAfterTest();
        $indicator = $OUTPUT->pix_icon('i/valid', get_string('yes')) . get_string('contentselected', 'core_ltix');
        foreach ($expected->multiple ?? array_filter([$expected]) as $formdata) {
            $formdata->selectcontentindicator = $indicator;
        }

        $formdata = (new content_item_to_form_formatter())->format($contentitems, $this->create_tool($toolconfig));

        $this->assertEquals($expected, $formdata);
    }

    /**
     * An item with an empty title is named after the tool.
     */
    public function test_format_empty_title(): void {
        $this->resetAfterTest();
        $tool = $this->create_tool(['name' => 'Tool name', 'baseurl' => 'https://example.com/tool']);

        $formdata = (new content_item_to_form_formatter())->format([(object) ['title' => '']], $tool);

        $this->assertSame('Tool name', $formdata->name);
        $this->assertEquals($tool->id, $formdata->typeid);
    }

    /**
     * Empty custom parameters may be an array, as PHP tools encode an empty one that way.
     */
    public function test_format_empty_custom_parameters(): void {
        $this->resetAfterTest();
        $tool = $this->create_tool([
            'name' => 'Tool name',
            'baseurl' => 'https://example.com/tool',
            'lti_acceptgrades' => constants::LTI_SETTING_ALWAYS,
        ]);
        $item = (object) ['custom' => [], 'lineItem' => (object) ['submissionReview' => (object) ['custom' => []]]];

        $formdata = (new content_item_to_form_formatter())->format([$item], $tool);

        $this->assertSame('', $formdata->instructorcustomparameters);
        $this->assertSame('', $formdata->lineitemsubreviewparams);
    }

    /**
     * The tool's grade setting and the line item decide if the activity accepts grades.
     *
     * @param int|string $setting the "Accept grades from the tool" setting of the tool.
     * @param bool $haslineitem true if the content item has a line item.
     * @param int|null $expected the maximum grade, or null if grades are not accepted.
     */
    #[DataProvider('accept_grades_provider')]
    public function test_format_accept_grades(int|string $setting, bool $haslineitem, ?int $expected): void {
        $this->resetAfterTest();
        $tool = $this->create_tool([
            'name' => 'Tool name',
            'baseurl' => 'https://example.com/tool',
            'lti_acceptgrades' => $setting,
        ]);
        $item = (object) ['title' => 'Item'];
        if ($haslineitem) {
            $item->lineItem = (object) ['scoreConstraints' => (object) ['normalMaximum' => 50]];
        }

        $formdata = (new content_item_to_form_formatter())->format([$item], $tool);

        $accepted = $expected === null ? constants::LTI_SETTING_NEVER : constants::LTI_SETTING_ALWAYS;
        $this->assertSame($accepted, $formdata->instructorchoiceacceptgrades);
        $this->assertSame($expected, $formdata->grade_modgrade_point ?? null);
        $this->assertSame($haslineitem && $expected !== null, isset($formdata->lineitemresourceid));
    }

    /**
     * Provide tool settings and line items.
     *
     * @return array
     */
    public static function accept_grades_provider(): array {
        return [
            'Never, with a line item' => [constants::LTI_SETTING_NEVER, true, null],
            'Not set, with a line item' => ['', true, null],
            'Delegated, no line item' => [constants::LTI_SETTING_DELEGATE, false, null],
            'Delegated, with a line item' => [constants::LTI_SETTING_DELEGATE, true, 50],
            'Always, no line item' => [constants::LTI_SETTING_ALWAYS, false, 100],
            'Always, with a line item' => [constants::LTI_SETTING_ALWAYS, true, 50],
        ];
    }

    /**
     * Create a tool.
     *
     * @param array $config the settings of the tool.
     * @return object the tool.
     */
    private function create_tool(array $config): object {
        return \core_ltix\helper::get_type(
            $this->getDataGenerator()->get_plugin_generator('core_ltix')->create_tool_types($config)
        );
    }

    /**
     * Data provider for test_format().
     *
     * @return array
     */
    public static function format_provider(): array {
        return [
            'Content items: No content items.' => [
                // The content item data.
                [],
                // The tool configuration parameters.
                [
                    'name' => 'Tool name',
                    'baseurl' => 'http://example.com/tool/1',
                    'coursevisible' => constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER,
                    'state' => constants::LTI_TOOL_STATE_CONFIGURED,
                    'lti_contentitem' => 1,
                ],
                // The expected return.
                null,
            ],
            'Content items: single, no icon; ' .
            'Tool: LTI v1.3, never accept grades.' => [
                // The content item data.
                [
                    (object) [
                        'title' => 'Assignment 1',
                        'text' => 'Description text',
                        'url' => 'http://example.com/tool/1/contentitem/1',
                        'custom' => (object) [
                            'id' => 'id12345',
                        ],
                        '@type' => 'LtiLinkItem',
                        'mediaType' => 'application\/vnd.ims.lti.v1.ltilink',
                        'placementAdvice' => 'iframe',
                    ],
                ],
                // The tool configuration parameters.
                [
                    'name' => 'Tool name',
                    'baseurl' => 'http://example.com/tool/1',
                    'coursevisible' => constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER,
                    'state' => constants::LTI_TOOL_STATE_CONFIGURED,
                    'lti_contentitem' => 1,
                    'lti_acceptgrades' => constants::LTI_SETTING_NEVER,
                    'ltiversion' => constants::LTI_VERSION_1P3,
                ],
                // The expected return.
                (object) [
                    'name' => 'Assignment 1',
                    'introeditor' => ['text' => 'Description text', 'format' => FORMAT_PLAIN],
                    'toolurl' => 'http://example.com/tool/1/contentitem/1',
                    'typeid' => 0,
                    'instructorchoiceacceptgrades' => constants::LTI_SETTING_NEVER,
                    'instructorchoicesendname' => constants::LTI_SETTING_NEVER,
                    'instructorchoicesendemailaddr' => constants::LTI_SETTING_NEVER,
                    'launchcontainer' => constants::LTI_LAUNCH_CONTAINER_DEFAULT,
                    'instructorcustomparameters' => 'id=id12345',
                ],
            ],
            'Content items: single, icon (standard), no line item; ' .
            'Tool: LTI v1.0, always accept grades.' => [
                // The content item data.
                [
                    (object) [
                        'title' => 'Assignment 1',
                        'text' => 'Description text',
                        'url' => 'http://example.com/tool/1/contentitem/1',
                        'custom' => (object) [
                            'id' => 'id12345',
                        ],
                        'icon' => (object) [
                            '@id' => 'http://example.com/tool/1/contentitem/1/icon',
                        ],
                        '@type' => 'LtiLinkItem',
                        'mediaType' => 'application\/vnd.ims.lti.v1.ltilink',
                        'placementAdvice' => 'iframe',
                    ],
                ],
                // The tool configuration parameters.
                [
                    'name' => 'Tool name',
                    'baseurl' => 'http://example.com/tool/1',
                    'coursevisible' => constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER,
                    'state' => constants::LTI_TOOL_STATE_CONFIGURED,
                    'lti_contentitem' => 1,
                    'lti_acceptgrades' => constants::LTI_SETTING_ALWAYS,
                    'ltiversion' => constants::LTI_VERSION_1,
                ],
                // The expected return.
                (object) [
                    'name' => 'Assignment 1',
                    'introeditor' => ['text' => 'Description text', 'format' => FORMAT_PLAIN],
                    'icon' => 'http://example.com/tool/1/contentitem/1/icon',
                    'toolurl' => 'http://example.com/tool/1/contentitem/1',
                    'typeid' => 0,
                    'instructorchoicesendname' => constants::LTI_SETTING_NEVER,
                    'instructorchoicesendemailaddr' => constants::LTI_SETTING_NEVER,
                    'launchcontainer' => constants::LTI_LAUNCH_CONTAINER_DEFAULT,
                    'instructorchoiceacceptgrades' => constants::LTI_SETTING_ALWAYS,
                    'grade_modgrade_point' => 100,
                    'instructorcustomparameters' => 'id=id12345',
                ],
            ],
            'Content items: single, icon (secure), line item; ' .
            'Tool: LTI v2.0, always accept grades.' => [
                // The content item data.
                [
                    (object) [
                        'title' => 'Assignment 1',
                        'text' => 'Description text',
                        'url' => 'https://example.com/tool/1/contentitem/1',
                        'custom' => (object) [
                            'id' => 'id12345',
                        ],
                        'icon' => (object) [
                            '@id' => 'https://example.com/tool/1/contentitem/1/icon',
                        ],
                        '@type' => 'LtiLinkItem',
                        'mediaType' => 'application\/vnd.ims.lti.v1.ltilink',
                        'placementAdvice' => 'iframe',
                        'lineItem' => (object) [
                            '@type' => 'LineItem',
                            'scoreConstraints' => (object) [
                                '@type' => 'NumericLimits',
                                'totalMaximum' => 80,
                                'normalMaximum' => 90,
                            ],
                        ],
                    ],
                ],
                // The tool configuration parameters.
                [
                    'name' => 'Tool name',
                    'baseurl' => 'http://example.com/tool/1',
                    'coursevisible' => constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER,
                    'state' => constants::LTI_TOOL_STATE_CONFIGURED,
                    'lti_contentitem' => 1,
                    'lti_acceptgrades' => constants::LTI_SETTING_ALWAYS,
                    'ltiversion' => constants::LTI_VERSION_2,
                ],
                // The expected return.
                (object) [
                    'name' => 'Assignment 1',
                    'introeditor' => ['text' => 'Description text', 'format' => FORMAT_PLAIN],
                    'secureicon' => 'https://example.com/tool/1/contentitem/1/icon',
                    'toolurl' => 'https://example.com/tool/1/contentitem/1',
                    'typeid' => 0,
                    'instructorchoicesendname' => constants::LTI_SETTING_NEVER,
                    'instructorchoicesendemailaddr' => constants::LTI_SETTING_NEVER,
                    'launchcontainer' => constants::LTI_LAUNCH_CONTAINER_DEFAULT,
                    'instructorchoiceacceptgrades' => constants::LTI_SETTING_NEVER,
                    'instructorcustomparameters' => 'id=id12345',
                ],
            ],
            'Content items: single, no title, no text, no custom params, has line item; ' .
            'Tool: LTI v1.3, always accept grades.' => [
                // The content item data.
                [
                    (object) [
                        'url' => 'https://example.com/tool/1/contentitem/1',
                        'icon' => (object) [
                            '@id' => 'https://example.com/tool/1/contentitem/1/icon',
                        ],
                        '@type' => 'LtiLinkItem',
                        'mediaType' => 'application\/vnd.ims.lti.v1.ltilink',
                        'placementAdvice' => 'iframe',
                        'lineItem' => (object) [
                            '@type' => 'LineItem',
                            'scoreConstraints' => (object) [
                                '@type' => 'NumericLimits',
                                'totalMaximum' => 80,
                                'normalMaximum' => 90,
                            ],
                            'assignedActivity' => (object) [
                                'activityId' => '12345',
                            ],
                            'tag' => 'final',
                            'submissionReview' => (object) [],
                        ],
                    ],
                ],
                // The tool configuration parameters.
                [
                    'name' => 'Tool name',
                    'baseurl' => 'http://example.com/tool/1',
                    'coursevisible' => constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER,
                    'state' => constants::LTI_TOOL_STATE_CONFIGURED,
                    'lti_contentitem' => 1,
                    'lti_acceptgrades' => constants::LTI_SETTING_ALWAYS,
                    'ltiversion' => constants::LTI_VERSION_1P3,
                ],
                // The expected return.
                (object) [
                    'name' => 'Tool name',
                    'introeditor' => ['text' => '', 'format' => FORMAT_PLAIN],
                    'secureicon' => 'https://example.com/tool/1/contentitem/1/icon',
                    'toolurl' => 'https://example.com/tool/1/contentitem/1',
                    'typeid' => 0,
                    'instructorchoicesendname' => constants::LTI_SETTING_NEVER,
                    'instructorchoicesendemailaddr' => constants::LTI_SETTING_NEVER,
                    'launchcontainer' => constants::LTI_LAUNCH_CONTAINER_DEFAULT,
                    'instructorchoiceacceptgrades' => constants::LTI_SETTING_ALWAYS,
                    'grade_modgrade_point' => 80,
                    'lineitemresourceid' => '12345',
                    'lineitemtag' => 'final',
                    'lineitemsubreviewurl' => 'DEFAULT',
                    'lineitemsubreviewparams' => '',
                ],
            ],
            'Content items: multiple; ' .
            'Tool: LTI v1.3, always accept grades.' => [
                // The content item data.
                [
                    (object) [
                        'url' => 'https://example.com/tool/1/contentitem/1',
                        'icon' => (object) [
                            '@id' => 'https://example.com/tool/1/contentitem/1/icon',
                        ],
                        '@type' => 'LtiLinkItem',
                        'mediaType' => 'application\/vnd.ims.lti.v1.ltilink',
                        'placementAdvice' => 'iframe',
                        'lineItem' => (object) [
                            '@type' => 'LineItem',
                            'scoreConstraints' => (object) [
                                '@type' => 'NumericLimits',
                                'totalMaximum' => 80,
                            ],
                            'tag' => 'final',
                        ],
                    ],
                    (object) [
                        'title' => 'Assignment 1',
                        'text' => 'Description text 1',
                        'url' => 'https://example.com/tool/1/contentitem/2',
                        'icon' => (object) [
                            '@id' => 'https://example.com/tool/1/contentitem/2/icon',
                        ],
                        '@type' => 'LtiLinkItem',
                        'mediaType' => 'application\/vnd.ims.lti.v1.ltilink',
                        'placementAdvice' => 'iframe',
                        'lineItem' => (object) [
                            '@type' => 'LineItem',
                            'scoreConstraints' => (object) [
                                '@type' => 'NumericLimits',
                                'normalMaximum' => 90,

                            ],
                            'assignedActivity' => (object) [
                                'activityId' => '12345',
                            ],
                            'tag' => 'final',
                            'submissionReview' => (object) [
                                'url' => 'https://testsub.url',
                                'custom' => (object) ['a' => 'b'],
                            ],
                        ],
                    ],
                    (object) [
                        'title' => 'Assignment 2',
                        'text' => 'Description text 2',
                        'url' => 'https://example.com/tool/1/contentitem/3',
                        'custom' => (object) [
                            'id' => 'id12345',
                        ],
                        '@type' => 'LtiLinkItem',
                        'mediaType' => 'application\/vnd.ims.lti.v1.ltilink',
                        'placementAdvice' => 'iframe',
                    ],
                ],
                // The tool configuration parameters.
                [
                    'name' => 'Tool name',
                    'baseurl' => 'http://example.com/tool/1',
                    'coursevisible' => constants::LTI_COURSEVISIBLE_ACTIVITYCHOOSER,
                    'state' => constants::LTI_TOOL_STATE_CONFIGURED,
                    'lti_contentitem' => 1,
                    'lti_acceptgrades' => constants::LTI_SETTING_ALWAYS,
                    'ltiversion' => constants::LTI_VERSION_1P3,
                ],
                // The expected return.
                (object) [
                    'multiple' => [
                        (object) [
                            'name' => 'Tool name',
                            'introeditor' => ['text' => '', 'format' => FORMAT_PLAIN],
                            'secureicon' => 'https://example.com/tool/1/contentitem/1/icon',
                            'toolurl' => 'https://example.com/tool/1/contentitem/1',
                            'typeid' => 0,
                            'instructorchoicesendname' => constants::LTI_SETTING_NEVER,
                            'instructorchoicesendemailaddr' => constants::LTI_SETTING_NEVER,
                            'launchcontainer' => constants::LTI_LAUNCH_CONTAINER_DEFAULT,
                            'instructorchoiceacceptgrades' => constants::LTI_SETTING_ALWAYS,
                            'grade_modgrade_point' => 80,
                            'lineitemresourceid' => '',
                            'lineitemtag' => 'final',
                            'lineitemsubreviewurl' => '',
                            'lineitemsubreviewparams' => '',
                        ],
                        (object) [
                            'name' => 'Assignment 1',
                            'introeditor' => ['text' => 'Description text 1', 'format' => FORMAT_PLAIN],
                            'secureicon' => 'https://example.com/tool/1/contentitem/2/icon',
                            'toolurl' => 'https://example.com/tool/1/contentitem/2',
                            'typeid' => 0,
                            'instructorchoicesendname' => constants::LTI_SETTING_NEVER,
                            'instructorchoicesendemailaddr' => constants::LTI_SETTING_NEVER,
                            'launchcontainer' => constants::LTI_LAUNCH_CONTAINER_DEFAULT,
                            'instructorchoiceacceptgrades' => constants::LTI_SETTING_ALWAYS,
                            'grade_modgrade_point' => 90,
                            'lineitemresourceid' => '12345',
                            'lineitemtag' => 'final',
                            'lineitemsubreviewurl' => 'https://testsub.url',
                            'lineitemsubreviewparams' => 'a=b',
                        ],
                        (object) [
                            'name' => 'Assignment 2',
                            'introeditor' => ['text' => 'Description text 2', 'format' => FORMAT_PLAIN],
                            'toolurl' => 'https://example.com/tool/1/contentitem/3',
                            'typeid' => 0,
                            'instructorchoicesendname' => constants::LTI_SETTING_NEVER,
                            'instructorchoicesendemailaddr' => constants::LTI_SETTING_NEVER,
                            'launchcontainer' => constants::LTI_LAUNCH_CONTAINER_DEFAULT,
                            'instructorchoiceacceptgrades' => constants::LTI_SETTING_ALWAYS,
                            'grade_modgrade_point' => 100,
                            'instructorcustomparameters' => 'id=id12345',
                        ],
                    ],
                ],
            ],
        ];
    }
}
