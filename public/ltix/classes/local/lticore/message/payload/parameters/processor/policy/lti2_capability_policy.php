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

namespace core_ltix\local\lticore\message\payload\parameters\processor\policy;

use core_ltix\helper;
use core_ltix\local\lticore\lti_version;
use core_ltix\local\lticore\message\context\collection\launch_context;
use core_ltix\local\lticore\message\context\item\tool_context;
use core_ltix\local\lticore\message\payload\parameters\pipeline\core\parameters_processor;

/**
 * Policy processor which only sends an LTI 2.0 tool the parameters its enabled capabilities allow.
 *
 * Custom parameters, and the parameters describing the message and the platform, are always sent.
 * Only operates on v2p0 parameter pipelines. It runs last, so that variable substitution can use all of the parameters.
 *
 * @internal
 * @package    core_ltix
 * @copyright  2027 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final readonly class lti2_capability_policy implements parameters_processor {
    /** @var string[] Parameters which an LTI 2.0 tool receives whatever its capabilities are. */
    private const array ALWAYS_SENT_KEYS = [
        'ext_lms',
        'launch_presentation_document_target',
        'launch_presentation_locale',
        'launch_presentation_return_url',
        'lti_message_type',
        'lti_version',
        'oauth_callback',
        'resource_link_id',
        'tool_consumer_info_product_family_code',
        'tool_consumer_info_version',
        'tool_consumer_instance_description',
        'tool_consumer_instance_guid',
        'tool_consumer_instance_name',
    ];

    #[\Override]
    public function process(array $parameters, launch_context $data): array {
        $tool = $data->require(tool_context::class)->toolconfig->tool;

        if ($tool->ltiversion !== lti_version::LTI_VERSION_2->value) {
            return $parameters;
        }

        // The capabilities field is empty when none are enabled.
        $capabilities = (object) ['enabledcapability' => $tool->enabledcapability ?? ''];
        $allowed = helper::build_request_lti2($capabilities, $parameters);

        return array_filter(
            $parameters,
            fn(string $key): bool => str_starts_with($key, 'custom_')
                || in_array($key, self::ALWAYS_SENT_KEYS)
                || array_key_exists($key, $allowed),
            ARRAY_FILTER_USE_KEY
        );
    }
}
