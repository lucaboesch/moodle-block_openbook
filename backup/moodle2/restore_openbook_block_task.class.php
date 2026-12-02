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
 * Define all the restore steps that will be used by the restore_block_task.
 *
 * @package   block_openbook
 * @author    University of Geneva, E-Learning Team and Bern University of Applied Sciences
 * @copyright 2025 University of Geneva {@link http://www.unige.ch} Bern University of Applied Sciences {@link http://www.bfh.ch}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Specialised restore task for the openbook block
 * (using execute_after_tasks for recoding of the referenced openbook activity).
 *
 * @package   block_openbook
 * @copyright 2025 University of Geneva {@link http://www.unige.ch} Bern University of Applied Sciences {@link http://www.bfh.ch}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_openbook_block_task extends restore_block_task {
    /**
     * Define (add) particular settings this block can have.
     */
    protected function define_my_settings() {
    }

    /**
     * Define (add) particular steps this block can have.
     */
    protected function define_my_steps() {
    }

    /**
     * Define the associated file areas.
     *
     * @return array
     */
    public function get_fileareas() {
        return []; // No associated fileareas.
    }

    /**
     * Define special handling of configdata.
     *
     * @return array
     */
    public function get_configdata_encoded_attributes() {
        return []; // No special handling of configdata.
    }

    /**
     * This function, executed after all the tasks in the plan have been executed, will
     * perform the recode of the referenced openbook activity for the block. This must be
     * done here and not in the normal execution steps because the activity can be restored
     * after the block.
     */
    public function after_restore() {
        global $DB;

        // Get the blockid.
        $blockid = $this->get_blockid();

        if (!$configdata = $DB->get_field('block_instances', 'configdata', ['id' => $blockid])) {
            return;
        }

        $config = $this->decode_configdata($configdata);
        if (empty($config->openbook)) {
            return;
        }

        // Preferred path: the referenced Openbook activity was part of this backup, so remap the stored
        // instance id to the newly restored instance using the mapping registered by mod_openbook's restore.
        if ($mapping = restore_dbops::get_backup_ids_record($this->get_restoreid(), 'openbook', $config->openbook)) {
            $config->openbook = $mapping->newitemid;

            // Encode and save the config.
            $configdata = base64_encode(serialize($config));
            $DB->set_field('block_instances', 'configdata', $configdata, ['id' => $blockid]);
            return;
        }

        // Fallback path: there is no id mapping because the referenced Openbook activity was not part of
        // this backup, for example during a course import. Try to reconnect the block by searching the
        // target course for an Openbook activity with the same name as the one linked in the source course.
        // This is only possible when the source activity name was stored in the block config at save time.
        if (empty($config->openbookname)) {
            // Old block config without a stored name: nothing to match against, leave the block as is.
            return;
        }

        $matches = $DB->get_records(
            'openbook',
            ['course' => $this->get_courseid(), 'name' => $config->openbookname],
            '',
            'id'
        );

        if (count($matches) == 1) {
            // Exactly one matching activity found: reconnect the block to it automatically.
            $match = reset($matches);
            $config->openbook = $match->id;
            $this->log('block_openbook: reconnected the block to the Openbook resource folder activity "' .
                $config->openbookname . '" found by name in the target course.', backup::LOG_INFO);
        } else {
            // None or more than one matching activity found: leave the block unlinked so it does not point
            // to an unrelated activity, and warn about it in the restore log.
            $config->openbook = 0;
            $this->log('block_openbook: could not reconnect the block automatically because ' . count($matches) .
                ' Openbook resource folder activities named "' . $config->openbookname .
                '" were found in the target course. The block has been left unlinked.', backup::LOG_WARNING);
        }

        // Encode and save the updated config.
        $configdata = base64_encode(serialize($config));
        $DB->set_field('block_instances', 'configdata', $configdata, ['id' => $blockid]);
    }

    /**
     * Define the contents in the block that must be processed by the link decoder.
     *
     * @return array
     */
    public static function define_decode_contents() {
        return [];
    }

    /**
     * Define the decoding rules for links belonging to the block to be executed by the link decoder.
     *
     * @return array
     */
    public static function define_decode_rules() {
        return [];
    }
}
