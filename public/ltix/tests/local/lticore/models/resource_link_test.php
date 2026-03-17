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

namespace core_ltix\local\lticore\models;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests covering resource_link.
 *
 * @package    core_ltix
 * @copyright  2024 Jake Dallimore <jrhdallimore@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(resource_link::class)]
final class resource_link_test extends \advanced_testcase {
    /**
     * Test creation using the bare minimum number of fields (those required).
     *
     * @param array $setdata the data to pass to set().
     * @param array $expecteddata the expected dataset, to compare with calls to get().
     * @param null|string $expectedexception the exception type to expect, if any, else null.
     * @return void
     */
    #[DataProvider('create_resource_link_provider')]
    public function test_resource_link_creation(array $setdata, array $expecteddata, ?string $expectedexception = null): void {
        $this->resetAfterTest();

        $rl = new resource_link();

        if (!is_null($expectedexception)) {
            $this->expectException($expectedexception);
        }
        foreach ($setdata as $name => $value) {
            $rl->set($name, $value);
        }
        $rl->save();

        foreach ($expecteddata as $name => $value) {
            $this->assertEquals($value, $rl->get($name));
        }
    }

    /**
     * Data provider for test_resource_link_creation.
     *
     * @return array The test cases.
     */
    public static function create_resource_link_provider(): array {
        // A valid dataset, which each exceptional case overrides in a single field.
        $valid = [
            'typeid' => 4,
            'component' => 'mod_lti',
            'itemtype' => 'mod_lti:activityplacement',
            'itemid' => 432,
            'contextid' => 33,
            'url' => 'http://tool.example.com/my/resource',
            'title' => 'My resource',
        ];

        return [
            'minimal set, required fields only' => [
                'setdata' => [
                    'typeid' => 4,
                    'component' => 'mod_lti',
                    'itemtype' => 'mod_lti:activityplacement',
                    'itemid' => 432,
                    'contextid' => 33,
                    'url' => (new \moodle_url('http://tool.example.com/my/resource'))->out(false),
                    'title' => 'My resource',
                ],
                'expecteddata' => [
                    'typeid' => 4,
                    'component' => 'mod_lti',
                    'itemtype' => 'mod_lti:activityplacement',
                    'itemid' => 432,
                    'contextid' => 33,
                    'url' => 'http://tool.example.com/my/resource',
                    'title' => 'My resource',
                    'text' => null,
                    'textformat' => FORMAT_MOODLE,
                    'gradable' => false,
                    'launchcontainer' => \core_ltix\constants::LTI_LAUNCH_CONTAINER_DEFAULT,
                    'customparams' => null,
                    'icon' => null,
                    'servicesalt' => null,
                ],
            ],
            'full set, all fields specified' => [
                'setdata' => [
                    'typeid' => 4,
                    'component' => 'mod_lti',
                    'itemtype' => 'mod_lti:activityplacement',
                    'itemid' => 432,
                    'contextid' => 33,
                    'url' => (new \moodle_url('http://tool.example.com/my/resource'))->out(false),
                    'title' => 'My resource',
                    'text' => '<div>This is a larger description of the resource link</div>',
                    'textformat' => FORMAT_HTML,
                    'gradable' => true,
                    'launchcontainer' => \core_ltix\constants::LTI_LAUNCH_CONTAINER_EMBED_NO_BLOCKS,
                    'customparams' => 'id=abc-123-fff',
                    'icon' => (new \moodle_url('http://tool.example.com/my/resource/icon.png'))->out(false),
                    'servicesalt' => '664c4261e47d85.53212526',
                ],
                'expecteddata' => [
                    'typeid' => 4,
                    'component' => 'mod_lti',
                    'itemtype' => 'mod_lti:activityplacement',
                    'itemid' => 432,
                    'contextid' => 33,
                    'url' => 'http://tool.example.com/my/resource',
                    'title' => 'My resource',
                    'text' => '<div>This is a larger description of the resource link</div>',
                    'textformat' => FORMAT_HTML,
                    'gradable' => true,
                    'launchcontainer' => \core_ltix\constants::LTI_LAUNCH_CONTAINER_EMBED_NO_BLOCKS,
                    'customparams' => 'id=abc-123-fff',
                    'icon' => 'http://tool.example.com/my/resource/icon.png',
                    'servicesalt' => '664c4261e47d85.53212526',
                ],
            ],
            'Exceptional case, invalid launchcontainer value' => [
                'setdata' => array_merge($valid, [
                    'launchcontainer' => 999999,
                ]),
                'expecteddata' => [],
                'expectedexception' => \core\invalid_persistent_exception::class,
            ],
            'Exceptional case, invalid textformat value' => [
                'setdata' => array_merge($valid, [
                    'textformat' => 999999,
                ]),
                'expecteddata' => [],
                'expectedexception' => \core\invalid_persistent_exception::class,
            ],
            'Exceptional case, invalid url' => [
                'setdata' => array_merge($valid, [
                    'url' => 'javascript:alert(1)',
                ]),
                'expecteddata' => [],
                'expectedexception' => \core\invalid_persistent_exception::class,
            ],
            'Exceptional case, over-length title' => [
                'setdata' => array_merge($valid, [
                    'title' => str_repeat('a', 256),
                ]),
                'expecteddata' => [],
                'expectedexception' => \core\invalid_persistent_exception::class,
            ],
            'Exceptional case, over-length servicesalt' => [
                'setdata' => array_merge($valid, [
                    'servicesalt' => str_repeat('a', 41),
                ]),
                'expecteddata' => [],
                'expectedexception' => \core\invalid_persistent_exception::class,
            ],
            'Exceptional case, over-length itemtype' => [
                'setdata' => array_merge($valid, [
                    'itemtype' => str_repeat('a', 101),
                ]),
                'expecteddata' => [],
                'expectedexception' => \core\invalid_persistent_exception::class,
            ],
            'Exceptional case, itemtype containing markup' => [
                'setdata' => array_merge($valid, [
                    'itemtype' => '<b>x</b>',
                ]),
                'expecteddata' => [],
                'expectedexception' => \core\invalid_persistent_exception::class,
            ],
            'Exceptional case, itemtype containing whitespace' => [
                'setdata' => array_merge($valid, [
                    'itemtype' => 'mod lti',
                ]),
                'expecteddata' => [],
                'expectedexception' => \core\invalid_persistent_exception::class,
            ],
            'Boundary case, maximum length title and servicesalt' => [
                'setdata' => array_merge($valid, [
                    'title' => str_repeat('a', 255),
                    'servicesalt' => str_repeat('b', 40),
                ]),
                'expecteddata' => [
                    'title' => str_repeat('a', 255),
                    'servicesalt' => str_repeat('b', 40),
                ],
            ],
            'customparams are stored raw' => [
                'setdata' => array_merge($valid, [
                    'customparams' => "a=1<2\nb=\$User.id\nc=x&y",
                ]),
                'expecteddata' => [
                    'customparams' => "a=1<2\nb=\$User.id\nc=x&y",
                ],
            ],
            'markdown text is stored unaltered' => [
                'setdata' => array_merge($valid, [
                    'text' => '# Heading <https://example.com> 1 < 2',
                    'textformat' => FORMAT_MARKDOWN,
                ]),
                'expecteddata' => [
                    'text' => '# Heading <https://example.com> 1 < 2',
                    'textformat' => FORMAT_MARKDOWN,
                ],
            ],
        ];
    }

    /**
     * Test the full create, read, update and delete cycle against the database.
     *
     * @return void
     */
    public function test_resource_link_crud_round_trip(): void {
        global $DB;
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);

        $rl = new resource_link(0, (object) [
            'typeid' => 4,
            'component' => 'mod_lti',
            'itemtype' => 'mod_lti:activityplacement',
            'itemid' => 432,
            'contextid' => 33,
            'url' => 'http://tool.example.com/my/resource',
            'title' => 'My resource',
            'gradable' => true,
        ]);
        $rl->create();
        $id = $rl->get('id');
        $this->assertGreaterThan(0, $id);

        // Reload from the database and check defaults and types.
        $reloaded = new resource_link($id);
        $this->assertSame(true, $reloaded->get('gradable'));
        $this->assertEquals(FORMAT_MOODLE, $reloaded->get('textformat'));
        $this->assertEquals(\core_ltix\constants::LTI_LAUNCH_CONTAINER_DEFAULT, $reloaded->get('launchcontainer'));
        $this->assertNull($reloaded->get('text'));
        $this->assertNull($reloaded->get('customparams'));
        $this->assertNull($reloaded->get('icon'));
        $this->assertNull($reloaded->get('servicesalt'));
        $this->assertGreaterThan(0, $reloaded->get('timecreated'));
        $this->assertGreaterThan(0, $reloaded->get('timemodified'));
        $this->assertEquals($rl->get('timecreated'), $reloaded->get('timecreated'));
        $this->assertEquals($user->id, $reloaded->get('usermodified'));

        // Update.
        $reloaded->set('title', 'Renamed');
        $reloaded->set('gradable', false);
        $reloaded->update();
        $updated = new resource_link($id);
        $this->assertSame('Renamed', $updated->get('title'));
        $this->assertSame(false, $updated->get('gradable'));

        // Delete.
        $updated->delete();
        $this->assertFalse($DB->record_exists(resource_link::TABLE, ['id' => $id]));
    }

    /**
     * Test that a duplicate component, itemtype, itemid and contextid is rejected by the unique index.
     *
     * @return void
     */
    public function test_resource_link_duplicate_is_rejected(): void {
        $this->resetAfterTest();

        $data = (object) [
            'typeid' => 4,
            'component' => 'mod_lti',
            'itemtype' => 'mod_lti:activityplacement',
            'itemid' => 432,
            'contextid' => 33,
            'url' => 'http://tool.example.com/my/resource',
            'title' => 'My resource',
        ];
        (new resource_link(0, $data))->create();

        // The same placement under a different context is allowed.
        $other = clone $data;
        $other->contextid = 34;
        (new resource_link(0, $other))->create();

        // The same placement under the same context surfaces the database's unique index violation.
        $this->expectException(\dml_write_exception::class);
        (new resource_link(0, $data))->create();
    }

    /**
     * A link is gradable only when its gradable property is set.
     */
    public function test_is_gradable(): void {
        $this->assertFalse((new resource_link())->is_gradable());
        $this->assertTrue((new resource_link(0, (object) ['gradable' => true]))->is_gradable());
    }
}
