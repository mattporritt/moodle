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

namespace core_ltix\local\placement;

use core\context;
use core\url;

/**
 * A content selection (deep linking) that the current user has started.
 *
 * The tool, context and placement type are kept in the session, so the return page checks the placement the selection was
 * started for, and not one named in the request.
 *
 * @package    core_ltix
 * @copyright  2026 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class content_item_selection {
    /** @var int The most selections kept in a session. The oldest are dropped, as closing the dialogue does not end one. */
    private const MAX_SELECTIONS = 10;

    /**
     * Constructor.
     *
     * @param string $id the selection id.
     * @param int $toolid the tool the content is selected from.
     * @param int $contextid the context the content is selected for.
     * @param string $placementtype the placement type string. e.g. 'mod_lti:activityplacement'.
     */
    private function __construct(
        /** @var string the selection id. */
        public readonly string $id,
        /** @var int the tool the content is selected from. */
        public readonly int $toolid,
        /** @var int the context the content is selected for. */
        public readonly int $contextid,
        /** @var string the placement type string. */
        public readonly string $placementtype,
    ) {
    }

    /**
     * Start a selection, keeping it in the user's session.
     *
     * @param int $toolid the tool the content is selected from.
     * @param context $context the context the content is selected for.
     * @param string $placementtype the placement type string.
     * @return self
     */
    public static function start(int $toolid, context $context, string $placementtype): self {
        global $SESSION;

        $id = random_string(20);
        $selections = $SESSION->ltix_contentitemselections ?? [];
        $selections[$id] = [$toolid, $context->id, $placementtype];
        $SESSION->ltix_contentitemselections = array_slice($selections, -self::MAX_SELECTIONS, null, true);

        return new self($id, $toolid, $context->id, $placementtype);
    }

    /**
     * Get a selection that the user started in this session.
     *
     * @param string $id the selection id.
     * @return self|null null if there is no such selection.
     */
    public static function get(string $id): ?self {
        global $SESSION;

        $selection = $SESSION->ltix_contentitemselections[$id] ?? null;

        return $selection ? new self($id, ...$selection) : null;
    }

    /**
     * Finish the selection, so that no more content can be returned for it.
     *
     * @return void
     */
    public function finish(): void {
        global $SESSION;

        unset($SESSION->ltix_contentitemselections[$this->id]);
    }

    /**
     * Get the URL that the tool returns the selected content to.
     *
     * @return url
     */
    public function get_return_url(): url {
        return new url('/ltix/contentitem_return.php', [
            'contextid' => $this->contextid,
            'id' => $this->toolid,
            'selection' => $this->id,
            'sesskey' => sesskey(),
        ]);
    }

    /**
     * Require that the user can select content for a placement in a context. The user must already be logged in to its course.
     *
     * @param context $context the context the content is selected for.
     * @param string $placementtype the placement type string.
     * @return void
     * @throws \core\exception\moodle_exception if the context is not a course or inside one, or the user lacks a capability.
     */
    public static function require_access(context $context, string $placementtype): void {
        if (!$context->get_course_context(false)) {
            throw new \core\exception\moodle_exception('invalidcontext');
        }

        require_capability('moodle/course:manageactivities', $context);
        placements_manager::get_instance()
            ->get_deeplinking_placement_instance($placementtype)
            ->content_item_selection_capabilities($context);
    }

    /**
     * Require that deep linking is on for a tool in a placement.
     *
     * @param int $toolid the tool the content is selected from.
     * @param string $placementtype the placement type string.
     * @return void
     * @throws \core\exception\moodle_exception if it is off, or the tool is not in the placement.
     */
    public static function require_deep_linking(int $toolid, string $placementtype): void {
        $config = placement_repository::get_placement_config_by_placement_type($toolid, $placementtype);
        if (empty($config->supports_deep_linking)) {
            throw new \core\exception\moodle_exception('errordeeplinkingnotsupported', 'core_ltix');
        }
    }
}
