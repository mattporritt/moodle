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

use core\url;
use core_ltix\constants;
use core_ltix\helper;
use core_ltix\local\placement\contentitemformatter\content_item_data_formatter;

/**
 * Turns the content items that a tool returns into activity form data.
 *
 * @package    mod_lti
 * @copyright  2025 Mihail Geshoski <mihail@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class content_item_to_form_formatter extends content_item_data_formatter {
    /**
     * Format the content items as activity form data.
     *
     * @param array $contentitems the content items the tool returned.
     * @param object $tool the tool, a record from the lti_types table.
     * @return object|null the form data of a single item, an object with the form data of each item in its 'multiple' property
     *     if there are several, or null if there are none.
     */
    #[\Override]
    public function format(array $contentitems, object $tool): ?object {
        if (!$contentitems) {
            return null;
        }

        $typeconfig = helper::get_type_type_config($tool->id);
        $formdata = array_map(
            fn(object $item): \stdClass => $this->content_item_to_form_data($item, $tool, $typeconfig),
            array_values($contentitems),
        );

        return count($formdata) === 1 ? $formdata[0] : (object) ['multiple' => $formdata];
    }

    /**
     * Turn one content item into activity form data.
     *
     * @param object $item the content item.
     * @param object $tool the tool, a record from the lti_types table.
     * @param object $typeconfig the tool's configuration, from \core_ltix\helper::get_type_type_config().
     * @return \stdClass the form data.
     */
    public function content_item_to_form_data(object $item, object $tool, object $typeconfig): \stdClass {
        global $OUTPUT;

        $data = [
            'name' => !empty($item->title) ? $item->title : $tool->name,
            'introeditor' => ['text' => $item->text ?? '', 'format' => FORMAT_PLAIN],
            'typeid' => $tool->id,
            'instructorchoiceacceptgrades' => constants::LTI_SETTING_NEVER,
            'instructorchoicesendname' => constants::LTI_SETTING_NEVER,
            'instructorchoicesendemailaddr' => constants::LTI_SETTING_NEVER,
            // Since 4.3, the launch container is set in the tool configuration and content items cannot change it.
            'launchcontainer' => constants::LTI_LAUNCH_CONTAINER_DEFAULT,
            'selectcontentindicator' => $OUTPUT->pix_icon('i/valid', get_string('yes')) .
                get_string('contentselected', 'core_ltix'),
        ];

        if (isset($item->icon->{'@id'})) {
            $iconurl = new url($item->icon->{'@id'});
            $data[strtolower($iconurl->get_scheme()) === 'https' ? 'secureicon' : 'icon'] = $iconurl->out(false);
        }

        if (isset($item->url)) {
            $data['toolurl'] = (new url($item->url))->out(false);
            $data['typeid'] = 0;
        }

        if (isset($item->custom)) {
            // Cast, as PHP tools encode empty custom parameters as an array.
            $data['instructorcustomparameters'] = helper::params_to_string((object) $item->custom);
        }

        return (object) array_merge($data, $this->get_grade_data($item, $tool, $typeconfig));
    }

    /**
     * Get the grade settings of a content item, from its line item and the tool's configuration.
     *
     * @param object $item the content item.
     * @param object $tool the tool, a record from the lti_types table.
     * @param object $typeconfig the tool's configuration.
     * @return array the form data to add, empty if the activity does not accept grades.
     */
    private function get_grade_data(object $item, object $tool, object $typeconfig): array {
        $acceptgrades = (int) ($typeconfig->lti_acceptgrades ?? constants::LTI_SETTING_NEVER);
        $always = $acceptgrades === constants::LTI_SETTING_ALWAYS;
        $haslineitem = isset($item->lineItem) && ($always || $acceptgrades === constants::LTI_SETTING_DELEGATE);

        if ($tool->ltiversion === constants::LTI_VERSION_2 || (!$always && !$haslineitem)) {
            return [];
        }

        // A tool that always accepts grades gets a grade item, whether the content item has a line item or not.
        $data = [
            'instructorchoiceacceptgrades' => constants::LTI_SETTING_ALWAYS,
            'grade_modgrade_point' => 100,
        ];
        if (!$haslineitem) {
            return $data;
        }

        $lineitem = $item->lineItem;
        $constraints = $lineitem->scoreConstraints ?? null;
        $data['grade_modgrade_point'] = $constraints->totalMaximum ?? $constraints->normalMaximum ?? 100;
        $data['lineitemresourceid'] = ($lineitem->assignedActivity->activityId ?? '') ?: '';
        $data['lineitemtag'] = ($lineitem->tag ?? '') ?: '';
        $data['lineitemsubreviewurl'] = '';
        $data['lineitemsubreviewparams'] = '';

        if (isset($lineitem->submissionReview)) {
            $review = $lineitem->submissionReview;
            $data['lineitemsubreviewurl'] = !empty($review->url) ? $review->url : 'DEFAULT';
            if (isset($review->custom)) {
                $data['lineitemsubreviewparams'] = helper::params_to_string((object) $review->custom);
            }
        }

        return $data;
    }
}
