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

namespace block_openbook;

use backup;
use backup_controller;
use restore_controller;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Tests for reconnecting the Openbook block to its activity during restore/import.
 *
 * @package   block_openbook
 * @category  test
 * @author    University of Geneva, E-Learning Team and Bern University of Applied Sciences
 * @copyright 2025 University of Geneva {@link http://www.unige.ch} Bern University of Applied Sciences {@link http://www.bfh.ch}
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\restore_openbook_block_task::class)]
final class restore_reconnect_test extends \advanced_testcase {
    /**
     * Create a course holding a quiz, an Openbook activity and an Openbook block on the quiz that links to it.
     *
     * @param string $openbookname name to give to the Openbook activity (and store in the block config).
     * @return array [course, quiz, openbook activity record, block_instances record]
     */
    protected function create_course_with_linked_block(string $openbookname): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $quiz = $generator->create_module('quiz', ['course' => $course->id]);
        $openbook = $generator->create_module('openbook', ['course' => $course->id, 'name' => $openbookname]);

        // Build the block config as block_openbook::instance_config_save() would: the activity instance id
        // plus the activity name, so the block can be reconnected by name when the id is unavailable.
        $config = (object) [
            'title' => '',
            'openbook' => $openbook->id,
            'openbookname' => $openbookname,
            'introductionlink' => 0,
        ];

        $quizcontext = \context_module::instance($quiz->cmid);
        $block = $generator->create_block('openbook', [
            'parentcontextid' => $quizcontext->id,
            'pagetypepattern' => 'mod-quiz-view',
            'configdata' => base64_encode(serialize($config)),
        ]);

        return [$course, $quiz, $openbook, $block];
    }

    /**
     * Decode the stored configdata of a block instance.
     *
     * @param int $blockid block instance id.
     * @return \stdClass decoded config.
     */
    protected function get_block_config(int $blockid): \stdClass {
        // Load the block through the block API so the stored configdata is decoded for us.
        $block = block_instance_by_id($blockid);
        return (object) $block->config;
    }

    /**
     * Back up a whole course and restore it into a target course.
     *
     * @param \stdClass $sourcecourse the course to back up.
     * @param int $targetcourseid the course to restore into.
     * @param int $target one of the backup::TARGET_* constants.
     * @param int|null $excludeopenbookcmid optional source course module id of an Openbook activity to exclude.
     * @return void
     */
    protected function backup_and_restore(
        \stdClass $sourcecourse,
        int $targetcourseid,
        int $target,
        ?int $excludeopenbookcmid = null
    ): void {
        global $USER;

        $bc = new backup_controller(
            backup::TYPE_1COURSE,
            $sourcecourse->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_IMPORT,
            $USER->id
        );
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();

        $rc = new restore_controller(
            $backupid,
            $targetcourseid,
            backup::INTERACTIVE_NO,
            backup::MODE_IMPORT,
            $USER->id,
            $target
        );

        if ($excludeopenbookcmid !== null) {
            // Simulate a course import where the Openbook activity itself is not brought across.
            $setting = $rc->get_plan()->get_setting('openbook_' . $excludeopenbookcmid . '_included');
            $setting->set_value(false);
        }

        $rc->execute_precheck();
        $rc->execute_plan();
        $rc->destroy();
    }

    /**
     * When the linked Openbook activity is part of the backup, the block is remapped to the restored instance.
     *
     * @covers ::backup_and_restore
     */
    public function test_restore_remaps_block_to_restored_activity_by_id(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        [$course1, , $openbook1] = $this->create_course_with_linked_block('Shared folder');

        $course2 = $this->getDataGenerator()->create_course();
        $this->backup_and_restore($course1, $course2->id, backup::TARGET_NEW_COURSE);

        // The restored course should have its own Openbook activity and the restored block should point to it.
        $restoredopenbook = $DB->get_record('openbook', ['course' => $course2->id], '*', MUST_EXIST);
        $this->assertNotEquals($openbook1->id, $restoredopenbook->id);

        $restoredblock = $DB->get_record(
            'block_instances',
            ['blockname' => 'openbook', 'parentcontextid' => $this->get_restored_quiz_context($course2->id)->id],
            '*',
            MUST_EXIST
        );
        $config = $this->get_block_config($restoredblock->id);
        $this->assertEquals($restoredopenbook->id, $config->openbook);
    }

    /**
     * When the activity is not part of the backup but a single same-named activity exists in the target course,
     * the block is reconnected to it by name.
     *
     * @covers ::backup_and_restore
     */
    public function test_restore_reconnects_block_by_name(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        [$course1, , $openbook1] = $this->create_course_with_linked_block('Shared folder');

        // Target course already contains an Openbook activity with the same name.
        $course2 = $this->getDataGenerator()->create_course();
        $target = $this->getDataGenerator()->create_module('openbook', ['course' => $course2->id, 'name' => 'Shared folder']);

        $this->backup_and_restore($course1, $course2->id, backup::TARGET_CURRENT_ADDING, $openbook1->cmid);

        // The source activity must not have been restored into the target course.
        $this->assertCount(1, $DB->get_records('openbook', ['course' => $course2->id]));

        $restoredblock = $DB->get_record(
            'block_instances',
            ['blockname' => 'openbook', 'parentcontextid' => $this->get_restored_quiz_context($course2->id)->id],
            '*',
            MUST_EXIST
        );
        $config = $this->get_block_config($restoredblock->id);
        $this->assertEquals($target->id, $config->openbook);
    }

    /**
     * When no same-named activity exists in the target course, the block is left unlinked.
     *
     * @covers ::backup_and_restore
     */
    public function test_restore_leaves_block_unlinked_when_no_match(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        [$course1, , $openbook1] = $this->create_course_with_linked_block('Shared folder');

        $course2 = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('openbook', ['course' => $course2->id, 'name' => 'A different folder']);

        $this->backup_and_restore($course1, $course2->id, backup::TARGET_CURRENT_ADDING, $openbook1->cmid);

        $restoredblock = $DB->get_record(
            'block_instances',
            ['blockname' => 'openbook', 'parentcontextid' => $this->get_restored_quiz_context($course2->id)->id],
            '*',
            MUST_EXIST
        );
        $config = $this->get_block_config($restoredblock->id);
        $this->assertEquals(0, $config->openbook);
    }

    /**
     * When more than one same-named activity exists in the target course, the block is left unlinked.
     *
     * @covers ::backup_and_restore
     */
    public function test_restore_leaves_block_unlinked_when_ambiguous(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        [$course1, , $openbook1] = $this->create_course_with_linked_block('Shared folder');

        $course2 = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('openbook', ['course' => $course2->id, 'name' => 'Shared folder']);
        $this->getDataGenerator()->create_module('openbook', ['course' => $course2->id, 'name' => 'Shared folder']);

        $this->backup_and_restore($course1, $course2->id, backup::TARGET_CURRENT_ADDING, $openbook1->cmid);

        $restoredblock = $DB->get_record(
            'block_instances',
            ['blockname' => 'openbook', 'parentcontextid' => $this->get_restored_quiz_context($course2->id)->id],
            '*',
            MUST_EXIST
        );
        $config = $this->get_block_config($restoredblock->id);
        $this->assertEquals(0, $config->openbook);
    }

    /**
     * Get the context of the (single) restored quiz in a course.
     *
     * @param int $courseid the course id.
     * @return \context_module the quiz module context.
     */
    protected function get_restored_quiz_context(int $courseid): \context_module {
        $modinfo = get_fast_modinfo($courseid);
        $quizzes = $modinfo->get_instances_of('quiz');
        $quiz = reset($quizzes);
        return \context_module::instance($quiz->id);
    }
}
