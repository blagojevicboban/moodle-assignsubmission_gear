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

namespace assignsubmission_gear;

use assign;
use assign_submission_gear;
use assignsubmission_gear\privacy\provider;
use context_module;
use core_privacy\local\metadata\collection;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Unit tests for the GEAR 3D assignment submission plugin.
 *
 * @package    assignsubmission_gear
 * @copyright  2026 Boban Blagojević
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(\assign_submission_gear::class)]
#[CoversClass(provider::class)]
final class locallib_test extends \advanced_testcase {
    /**
     * Create an assignment with GEAR submission enabled and an enrolled student.
     *
     * @return array{assign: assign, plugin: assign_submission_gear, student: \stdClass}
     */
    private function create_assign_with_gear(): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $instance = $this->getDataGenerator()->create_module('assign', [
            'course' => $course->id,
            'assignsubmission_gear_enabled' => 1,
            'assignsubmission_gear_model' => 'library:human_heart.glb',
        ]);
        $cm = get_coursemodule_from_instance('assign', $instance->id);
        $context = context_module::instance($cm->id);
        $assign = new assign($context, $cm, $course);
        $plugin = $assign->get_submission_plugin_by_type('gear');

        return ['assign' => $assign, 'plugin' => $plugin, 'student' => $student];
    }

    /**
     * Build a valid gear-v1 JSON payload with the requested number of 3D annotation pins.
     *
     * @param int $count
     * @return string
     */
    private function sample_payload(int $count): string {
        $points = [];
        for ($i = 1; $i <= $count; $i++) {
            $points[] = [
                'title' => 'Pin ' . $i,
                'text' => 'Annotation ' . $i,
                'part' => 'Aorta',
                'position' => [$i * 0.1, $i * 0.2, $i * 0.3],
            ];
        }
        return json_encode([
            'source' => 'library:human_heart.glb',
            'clip' => '',
            'points' => $points,
        ]);
    }

    /**
     * Saving valid 3D annotations stores them, reports non-empty and formats the summary count.
     */
    public function test_save_and_view_summary(): void {
        ['assign' => $assign, 'plugin' => $plugin, 'student' => $student] = $this->create_assign_with_gear();
        $submission = $assign->get_user_submission($student->id, true);

        $this->assertTrue($plugin->is_empty($submission));

        $this->assertTrue($plugin->save($submission, (object) [
            assign_submission_gear::FIELD => $this->sample_payload(2),
        ]));
        $this->assertFalse($plugin->is_empty($submission));

        $showviewlink = false;
        $summary = $plugin->view_summary($submission, $showviewlink);
        $this->assertTrue($showviewlink);
        $this->assertSame(get_string('summarycount', 'assignsubmission_gear', 2), $summary);

        // Updating replaces the stored payload and annotation count.
        $this->assertTrue($plugin->save($submission, (object) [
            assign_submission_gear::FIELD => $this->sample_payload(1),
        ]));
        $this->assertSame(
            get_string('summarycount', 'assignsubmission_gear', 1),
            $plugin->view_summary($submission, $showviewlink)
        );
    }

    /**
     * Malformed, empty or oversize payloads result in an empty submission.
     */
    public function test_invalid_and_oversize_payloads(): void {
        ['assign' => $assign, 'plugin' => $plugin, 'student' => $student] = $this->create_assign_with_gear();
        $submission = $assign->get_user_submission($student->id, true);

        $invalid = [
            '',
            'not-json',
            json_encode(['points' => [['position' => [0, 0, 0]]]]),
            json_encode(['source' => 'library:human_heart.glb', 'points' => []]),
            json_encode(['source' => 'library:human_heart.glb', 'points' => [['position' => [1, 2]]]]),
            str_repeat('x', assign_submission_gear::MAX_BYTES + 100),
        ];
        foreach ($invalid as $raw) {
            $this->assertTrue($plugin->save($submission, (object) [assign_submission_gear::FIELD => $raw]));
            $this->assertTrue($plugin->is_empty($submission));
        }
    }

    /**
     * Payloads with more than 30 pins are capped cleanly at 30.
     */
    public function test_points_capped_at_thirty(): void {
        ['assign' => $assign, 'plugin' => $plugin, 'student' => $student] = $this->create_assign_with_gear();
        $submission = $assign->get_user_submission($student->id, true);

        $this->assertTrue($plugin->save($submission, (object) [
            assign_submission_gear::FIELD => $this->sample_payload(35),
        ]));
        $showviewlink = false;
        $this->assertSame(
            get_string('summarycount', 'assignsubmission_gear', 30),
            $plugin->view_summary($submission, $showviewlink)
        );
    }

    /**
     * Copying, removing and deleting an assignment instance manage records cleanly.
     */
    public function test_copy_remove_and_delete_instance(): void {
        global $DB;
        ['assign' => $assign, 'plugin' => $plugin, 'student' => $student] = $this->create_assign_with_gear();
        $first = $assign->get_user_submission($student->id, true, 0);
        $second = $assign->get_user_submission($student->id, true, 1);

        $plugin->save($first, (object) [assign_submission_gear::FIELD => $this->sample_payload(2)]);

        $this->assertTrue($plugin->copy_submission($first, $second));
        $this->assertFalse($plugin->is_empty($second));

        $this->assertTrue($plugin->remove($first));
        $this->assertTrue($plugin->is_empty($first));
        $this->assertFalse($plugin->is_empty($second));

        $this->assertTrue($plugin->delete_instance());
        $this->assertSame(0, $DB->count_records('assignsubmission_gear', [
            'assignment' => $assign->get_instance()->id,
        ]));
    }

    /**
     * The privacy provider declares the assignsubmission_gear table.
     */
    public function test_privacy_metadata(): void {
        $collection = new collection('assignsubmission_gear');
        $result = provider::get_metadata($collection);
        $items = $result->get_collection();
        $this->assertCount(1, $items);
        $this->assertSame('assignsubmission_gear', $items[0]->get_name());
    }
}
