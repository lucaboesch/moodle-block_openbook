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

use advanced_testcase;
use block_openbook;
use context_course;

/**
 * PHPUnit block_openbook tests
 *
 * @package    block_openbook
 * @category   test
 * @copyright  2021 Sara Arjona (sara@moodle.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversDefaultClass \block_openbook
 */
final class openbook_test extends advanced_testcase {
    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../moodleblock.class.php');
        require_once(__DIR__ . '/../block_openbook.php');
        parent::setUpBeforeClass();
    }

    /**
     * Test the behaviour of can_block_be_added() method.
     *
     * @covers ::can_block_be_added
     */
    public function test_can_block_be_added(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        // Create a quiz and prepare the page where the block will be added.
        $course = $this->getDataGenerator()->create_course();
        /** @var mod_quiz_generator $quizgenerator */
        $quizgenerator = $this->getDataGenerator()->get_plugin_generator('mod_quiz');

        // Basic quiz settings.

        $quiz = $quizgenerator->create_instance(['course' => $course->id, 'timeclose' => 1200, 'timelimit' => 600]);

        $page = new \moodle_page();
        $page->set_context(\context_module::instance($quiz->cmid));
        $page->set_course($course);
        $page->set_pagelayout('standard');
        $page->set_pagetype("mod-quiz-view");
        $page->set_url('/mod/quiz/view.php?id=' . $quiz->cmid);

        $block = new block_openbook();
        $pluginclass = \core_plugin_manager::resolve_plugininfo_class('mod');

        // If openbook module is enabled, the method should return true.
        $pluginclass::enable_plugin('openbook', 1);
        $this->assertTrue($block->can_block_be_added($page));

        // However, if the openbook module is disabled, the method should return false.
        $pluginclass::enable_plugin('openbook', 0);
        $this->assertFalse($block->can_block_be_added($page));
    }

    /**
     * Build a configured block_openbook instance attached to a quiz, ready for get_content().
     *
     * @param \stdClass $course the course holding the quiz.
     * @param \stdClass $quiz the quiz the block lives on.
     * @param int $openbookid the Openbook activity instance id to connect to (0 for an unconnected block).
     * @return block_openbook the loaded block instance.
     */
    protected function make_block(\stdClass $course, \stdClass $quiz, int $openbookid): block_openbook {
        $config = (object) [
            'title' => '',
            'openbook' => $openbookid,
            'introductionlink' => 0,
        ];

        $quizcontext = \context_module::instance($quiz->cmid);
        $blockrecord = $this->getDataGenerator()->create_block('openbook', [
            'parentcontextid' => $quizcontext->id,
            'pagetypepattern' => 'mod-quiz-view',
            'configdata' => base64_encode(serialize($config)),
        ]);

        $page = new \moodle_page();
        $page->set_context($quizcontext);
        $page->set_course($course);
        $page->set_pagelayout('standard');
        $page->set_pagetype('mod-quiz-view');
        $page->set_url('/mod/quiz/view.php?id=' . $quiz->cmid);

        return block_instance('openbook', $blockrecord, $page);
    }

    /**
     * An unconnected block shows the warning to users who can add/manage the block.
     *
     * @covers ::get_content
     */
    public function test_get_content_unconnected_shows_warning_to_manager(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');

        $this->setUser($teacher);
        // A block with no Openbook configured (openbook id 0) is unconnected.
        $block = $this->make_block($course, $quiz, 0);
        $content = $block->get_content();

        $this->assertStringContainsString(
            get_string('unconnectedblock', 'block_openbook'),
            $content->text
        );
        $this->assertStringNotContainsString(
            get_string('connectedopenbookhidden', 'block_openbook'),
            $content->text
        );
    }

    /**
     * An unconnected block shows nothing to users who cannot add/manage the block (e.g. students).
     *
     * @covers ::get_content
     */
    public function test_get_content_unconnected_hidden_from_student(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $this->setUser($student);
        $block = $this->make_block($course, $quiz, 0);
        $content = $block->get_content();

        $this->assertSame('', $content->text);
    }

    /**
     * A block connected to a hidden/restricted Openbook shows the warning to users who can add/manage the block.
     *
     * @covers ::get_content
     */
    public function test_get_content_connected_hidden_shows_warning_to_capable_user(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $openbook = $this->getDataGenerator()->create_module('openbook', ['course' => $course->id]);

        // Hide the Openbook activity so it is not visible to students.
        set_coursemodule_visible($openbook->cmid, 0);
        rebuild_course_cache($course->id, true);

        // A student would normally lack the capability, so grant it to the student role for this course so we
        // exercise a user who holds block/openbook:addinstance but for whom the activity is not visible
        // (an editing teacher could view the hidden activity, so the block would render its files instead).
        $context = context_course::instance($course->id);
        $studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
        assign_capability('block/openbook:addinstance', CAP_ALLOW, $studentrole->id, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();

        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);

        $block = $this->make_block($course, $quiz, (int) $openbook->id);
        $content = $block->get_content();

        $this->assertStringContainsString(
            get_string('connectedopenbookhidden', 'block_openbook'),
            $content->text
        );
        $this->assertStringNotContainsString(
            get_string('unconnectedblock', 'block_openbook'),
            $content->text
        );
    }

    /**
     * A block whose Openbook is pending (asynchronous) deletion is treated as unconnected, not as hidden.
     *
     * When an activity is deleted, Moodle only flags its course module for deletion and removes it later via
     * cron. Until then the course_modules and openbook rows still exist, but the activity is effectively gone,
     * so the block must report itself as unconnected rather than connected-but-hidden.
     *
     * @covers ::get_content
     */
    public function test_get_content_pending_deletion_shows_unconnected_warning(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $openbook = $this->getDataGenerator()->create_module('openbook', ['course' => $course->id]);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');

        $this->setUser($teacher);
        $block = $this->make_block($course, $quiz, (int) $openbook->id);

        // Put the activity in the "asynchronous deletion pending" state that Moodle leaves it in after a delete
        // but before cron removes it: the course_modules and openbook rows still exist with deletioninprogress set.
        if (method_exists(\core_courseformat\local\cmactions::class, 'delete')) {
            \core_courseformat\formatactions::cm($course->id)->delete($openbook->cmid, true);
        } else {
            $DB->set_field('course_modules', 'deletioninprogress', 1, ['id' => $openbook->cmid]);
        }

        rebuild_course_cache($course->id, true);

        $content = $block->get_content();

        $this->assertStringContainsString(
            get_string('unconnectedblock', 'block_openbook'),
            $content->text
        );
        $this->assertStringNotContainsString(
            get_string('connectedopenbookhidden', 'block_openbook'),
            $content->text
        );
    }

    /**
     * A block connected to a hidden/restricted Openbook shows nothing to users without the capability.
     *
     * @covers ::get_content
     */
    public function test_get_content_connected_hidden_from_user_without_capability(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id]);
        $openbook = $this->getDataGenerator()->create_module('openbook', ['course' => $course->id]);

        set_coursemodule_visible($openbook->cmid, 0);
        rebuild_course_cache($course->id, true);

        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->setUser($student);

        $block = $this->make_block($course, $quiz, (int) $openbook->id);
        $content = $block->get_content();

        $this->assertSame('', $content->text);
    }
}
