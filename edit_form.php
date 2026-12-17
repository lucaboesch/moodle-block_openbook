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
 * Form for editing Openbook resource folder files block instances.
 *
 * @package   block_openbook
 * @author    University of Geneva, E-Learning Team and Bern University of Applied Sciences
 * @copyright 2025 University of Geneva {@link http://www.unige.ch} Bern University of Applied Sciences {@link http://www.bfh.ch}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_openbook_edit_form extends block_edit_form {
    #[\Override]
    protected function specific_definition($mform) {
        global $CFG, $DB;

        // Needed for the FILE_INTERNAL constant used to restrict the editor's return types.
        require_once($CFG->dirroot . '/repository/lib.php');

        // Fields for editing Openbook resource folder files block title and contents.
        $mform->addElement('header', 'configheader', get_string('blocksettings', 'block'));

        $mform->addElement('text', 'config_title', get_string('title', 'block_openbook'));
        $mform->setType('config_title', PARAM_TEXT);
        $mform->setDefault('config_title', get_string('pluginname', 'block_openbook'));

        // Select Openbook resource folders to put in dropdown box ...
        $openbooks = $DB->get_records_select_menu(
            'openbook',
            'course = ?',
            [$this->get_course_id()],
            'name',
            'id,name'
        );
        foreach ($openbooks as $key => $value) {
            $openbooks[$key] = strip_tags(format_string($value, true));
        }
        $mform->addElement('select', 'config_openbook', get_string('select_openbook', 'block_openbook'), $openbooks);

        // Whether the Openbook resource folder name in the introduction is linked to the activity.
        $introductionlinkoptions = [
            0 => get_string('introductionlink_link', 'block_openbook'),
            1 => get_string('introductionlink_nolink', 'block_openbook'),
        ];
        $mform->addElement(
            'select',
            'config_introductionlink',
            get_string('introductionlink', 'block_openbook'),
            $introductionlinkoptions
        );
        $mform->addHelpButton('config_introductionlink', 'introductionlink', 'block_openbook');
        $mform->setType('config_introductionlink', PARAM_INT);
        $mform->setDefault('config_introductionlink', 0);

        // Additional free text displayed underneath the files links.
        // Use an editor (TinyMCE) but without any file handling, so files and images cannot be added.
        // Setting maxfiles to 0 disables uploaded (internal) files, and restricting return_types to
        // FILE_INTERNAL only (i.e. removing FILE_EXTERNAL) disables external/URL files. Together this
        // hides the Image and Media Manager buttons, which are shown whenever either kind is allowed.
        $editoroptions = [
            'maxfiles' => 0,
            'maxbytes' => 0,
            'return_types' => FILE_INTERNAL,
            'context' => $this->block->context,
        ];
        $mform->addElement(
            'editor',
            'config_additionaltext',
            get_string('additionaltext', 'block_openbook'),
            null,
            $editoroptions
        );
        $mform->setType('config_additionaltext', PARAM_RAW);
        $mform->addHelpButton('config_additionaltext', 'additionaltext', 'block_openbook');
    }

    #[\Override]
    public function set_data($defaults) {
        // Prepare the editor value (text and format) from the stored block config.
        if (!empty($this->block->config) && !empty($this->block->config->additionaltext)) {
            $text = $this->block->config->additionaltext;
            $format = $this->block->config->additionaltextformat ?? FORMAT_HTML;
        } else {
            $text = '';
            $format = FORMAT_HTML;
        }
        $defaults->config_additionaltext = ['text' => $text, 'format' => $format];

        // Temporarily remove the raw text/format from the stored config. Otherwise parent::set_data()
        // (via block_edit_form::prepare_defaults()) copies every config field into its config_ counterpart
        // and would overwrite the editor's array value above with the raw string, emptying the editor.
        // Core block_html does the same unset/restore dance for exactly this reason.
        $savedtext = null;
        $savedformat = null;
        if (!empty($this->block->config)) {
            $savedtext = $this->block->config->additionaltext ?? null;
            $savedformat = $this->block->config->additionaltextformat ?? null;
            unset($this->block->config->additionaltext);
            unset($this->block->config->additionaltextformat);
        }

        parent::set_data($defaults);

        // Restore the config values we temporarily removed.
        if ($savedtext !== null || $savedformat !== null) {
            if (empty($this->block->config)) {
                $this->block->config = new stdClass();
            }
            if ($savedtext !== null) {
                $this->block->config->additionaltext = $savedtext;
            }
            if ($savedformat !== null) {
                $this->block->config->additionaltextformat = $savedformat;
            }
        }
    }

    /**
     * Returns id of the course where this block is located in one of its quizzes
     *
     * @return int
     */
    protected function get_course_id(): int {
        if ($this->block->get_owning_activity()->id) {
            $cm = get_coursemodule_from_id('quiz', $this->block->get_owning_activity()->id);
            return $cm->course;
        }
        return 0;
    }

    /**
     * Display the configuration form when block is being added to the page
     *
     * @return bool
     */
    public static function display_form_when_adding(): bool {
        return true;
    }
}
