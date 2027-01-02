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

namespace core_ltix\local\lticore\message\payload\parameters\processor\resolver\common;

use core_ltix\helper;
use core_ltix\local\lticore\message\context\collection\launch_context;
use core_ltix\local\lticore\message\context\item\tool_context;
use core_ltix\local\lticore\message\payload\parameters\pipeline\core\parameters_processor;

/**
 * Resolves the custom parameters which an LTI 2.0 tool proxy registered for the tool.
 *
 * They have the lowest precedence, so this runs after the other custom parameter resolvers and keeps what they added.
 *
 * @internal
 * @package    core_ltix
 * @copyright  2027 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final readonly class tool_proxy_custom_resolver implements parameters_processor {
    #[\Override]
    public function process(array $parameters, launch_context $data): array {
        $tool = $data->require(tool_context::class)->toolconfig->tool;

        $proxyparams = [];
        foreach (helper::split_parameters($tool->parameter ?? '') as $key => $val) {
            $proxyparams['custom_' . $key] = $val;
        }

        // Being first also means a later parameter wins when two keys are the same once normalised.
        return array_merge($proxyparams, $parameters);
    }
}
