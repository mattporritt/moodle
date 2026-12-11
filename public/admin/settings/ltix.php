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

/**
 * Adds LTI settings links to admin tree.
 *
 * @package   core_ltix
 * @copyright 2024 Godson Ahamba
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// Tool configure page, sitting under 'ltix' category.
$toolconfigurepage = new admin_externalpage(
    'ltixtoolconfigure',
    get_string('manage_external_tools', 'core_ltix'),
    new moodle_url('/ltix/toolconfigure.php')
);
$ADMIN->add('ltix', $toolconfigurepage);

// Hidden proxies page.
$proxieslink = new admin_externalpage(
    'ltixtoolproxies',
    get_string('manage_tool_proxies', 'core_ltix'),
    new moodle_url('/ltix/toolproxies.php')
);
$proxieslink->hidden = true;
$ADMIN->add('ltix', $proxieslink);

// Now, add the old 'manage preconfigured tools' settings page but mark it hidden.
// It'll be linked to directly from ltix/toolconfigure.php.
$settings = new admin_settingpage('ltixsettings', new lang_string('manage_tools', 'core_ltix'), ['moodle/site:config'], true);
$ADMIN->add('ltix', $settings);

// Also include any ltixsource plugin settings under this same category.
foreach (core_plugin_manager::instance()->get_plugins_of_type('ltixsource') as $plugin) {
    /** @var \core\plugininfo\ltixsource $plugin */
    $plugin->load_settings($ADMIN, 'ltix', $hassiteconfig);
}

// The old ltisource plugins are still read.
foreach (core_plugin_manager::instance()->get_plugins_of_type('ltisource') as $plugin) {
    /** @var \core\plugininfo\ltixsource $plugin */
    $plugin->load_settings($ADMIN, 'ltix', $hassiteconfig);
}

if ($ADMIN->fulltree) {
    global $CFG;
    require_once($CFG->dirroot . '/ltix/constants.php');

    $types = \core_ltix\helper::filter_get_types(get_site()->id);

    $tab = optional_param('tab', '', PARAM_ALPHAEXT);
    $tabstates = [
        'lti_configured' => [get_string('active', 'core_ltix'), LTI_TOOL_STATE_CONFIGURED],
        'lti_pending' => [get_string('pending', 'core_ltix'), LTI_TOOL_STATE_PENDING],
        'lti_rejected' => [get_string('rejected', 'core_ltix'), LTI_TOOL_STATE_REJECTED],
    ];
    if (!array_key_exists($tab, $tabstates)) {
        $tab = 'lti_configured';
    }

    $tabs = [];
    foreach ($tabstates as $id => [$label, $state]) {
        $tools = \core_ltix\helper::filter_tool_types($types, $state);
        $tabs[] = [
            'id' => $id,
            'label' => $label,
            'active' => $id === $tab,
            'addlink' => $id === 'lti_configured',
            'content' => \core_ltix\helper::get_tool_table($tools, $id),
        ];
    }

    $addtypeurl = new moodle_url('/ltix/typessettings.php', ['action' => 'add', 'sesskey' => sesskey()]);
    $template = $OUTPUT->render_from_template('core_ltix/admin_tool_types', [
        'addtypeurl' => $addtypeurl->out(false),
        'addtype' => get_string('addtype', 'core_ltix'),
        'tabs' => $tabs,
    ]);
    $settings->add(new admin_setting_heading('lti_types', new lang_string('external_tool_types', 'core_ltix') .
        $OUTPUT->help_icon('main_admin', 'core_ltix'), $template));
}
