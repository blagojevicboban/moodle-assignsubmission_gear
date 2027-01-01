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
 * GEAR 3D submission plugin for Moodle Assignments.
 *
 * @package    assignsubmission_gear
 * @copyright  2026 Boban Blagojević
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


/**
 * Library class for the GEAR 3D submission plugin.
 *
 * @package    assignsubmission_gear
 * @copyright  2026 Boban Blagojević
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assign_submission_gear extends assign_submission_plugin {
    /** @var string Name of the form field holding the serialized submission payload. */
    const FIELD = 'assignsubmission_gear_data';

    /** @var int Maximum serialized submission size in bytes. */
    const MAX_BYTES = 131072;

    /**
     * Get the name of the submission plugin.
     *
     * @return string
     */
    public function get_name() {
        return get_string('pluginname', 'assignsubmission_gear');
    }

    /**
     * Fetch the submission record from assignsubmission_gear.
     *
     * @param int $submissionid
     * @return stdClass|false
     */
    private function get_record(int $submissionid) {
        global $DB;
        return $DB->get_record('assignsubmission_gear', ['submission' => $submissionid]);
    }

    /**
     * Validate and count items in the submitted payload.
     *
     * @param string $raw
     * @return array [string $cleanpayload, int $count]
     */
    protected function parse_payload(string $raw): array {
        $trimmed = trim($raw);
        if ($trimmed === '' || strlen($trimmed) > self::MAX_BYTES) {
            return ['', 0];
        }
        $decoded = json_decode($trimmed, true);
        if (!is_array($decoded) || empty($decoded['source']) || !is_array($decoded['points'] ?? null)) {
            return ['', 0];
        }
        $clean = [];
        foreach (array_slice($decoded['points'], 0, 30) as $pt) {
            if (!is_array($pt) || !is_array($pt['position'] ?? null) || count($pt['position']) !== 3) {
                continue;
            }
            $clean[] = [
                'title' => trim((string) ($pt['title'] ?? '')),
                'text' => trim((string) ($pt['text'] ?? '')),
                'part' => trim((string) ($pt['part'] ?? '')),
                'position' => [
                    (float) $pt['position'][0],
                    (float) $pt['position'][1],
                    (float) $pt['position'][2],
                ],
            ];
        }
        if (empty($clean)) {
            return ['', 0];
        }
        $payload = json_encode([
            'schema' => 'gear-v1',
            'source' => (string) $decoded['source'],
            'clip' => (string) ($decoded['clip'] ?? ''),
            'points' => $clean,
        ]);
        return [$payload, count($clean)];
    }

    /**
     * Settings for this submission plugin in the assignment form.
     *
     * @param MoodleQuickForm $mform
     * @return void
     */
    public function get_settings(MoodleQuickForm $mform) {
        $models = [
            'library:mechanical_gearbox.glb' => 'Mechanical Gearbox',
            'library:solar_system.glb' => 'Solar System',
            'library:human_heart.glb' => 'Human Heart',
            'library:engine_4stroke.glb' => '4-Stroke Engine',
            'library:nacl_crystal.glb' => 'NaCl Crystal',
            'library:dc_motor.glb' => 'DC Motor',
            'library:plant_cell.glb' => 'Plant Cell',
            'library:water_molecule.glb' => 'Water Molecule',
        ];
        $mform->addElement('select', 'assignsubmission_gear_model', get_string('model', 'assignsubmission_gear'), $models);
        $mform->addHelpButton('assignsubmission_gear_model', 'model', 'assignsubmission_gear');
        $defaultmodel = (string) ($this->get_config('model') ?: 'library:mechanical_gearbox.glb');
        $mform->setDefault('assignsubmission_gear_model', $defaultmodel);
        $mform->hideIf('assignsubmission_gear_model', 'assignsubmission_gear_enabled', 'notchecked');

        $mform->addElement('text', 'assignsubmission_gear_clip', get_string('clip', 'assignsubmission_gear'), ['size' => 25]);
        $mform->setType('assignsubmission_gear_clip', PARAM_ALPHANUMEXT);
        $mform->addHelpButton('assignsubmission_gear_clip', 'clip', 'assignsubmission_gear');
        $mform->setDefault('assignsubmission_gear_clip', (string) $this->get_config('clip'));
        $mform->hideIf('assignsubmission_gear_clip', 'assignsubmission_gear_enabled', 'notchecked');
    }

    /**
     * Save the settings for the GEAR 3D submission plugin.
     *
     * @param stdClass $data
     * @return bool
     */
    public function save_settings(stdClass $data) {
        $this->set_config('model', (string) ($data->assignsubmission_gear_model ?? 'library:mechanical_gearbox.glb'));
        $this->set_config('clip', trim((string) ($data->assignsubmission_gear_clip ?? '')));
        return true;
    }

    /**
     * Add form elements for the student submission editor.
     *
     * @param mixed $submission
     * @param MoodleQuickForm $mform
     * @param stdClass $data
     * @return bool
     */
    public function get_form_elements($submission, MoodleQuickForm $mform, stdClass $data) {
        global $PAGE;
        $stored = '';
        if ($submission) {
            $rec = $this->get_record((int) $submission->id);
            if ($rec && !empty($rec->payload)) {
                $stored = (string) $rec->payload;
            }
        }
        $mform->addElement('hidden', self::FIELD, $stored);
        $mform->setType(self::FIELD, PARAM_RAW);
        $hostid = 'assignsubmission_gear_editor_' . ($submission ? (int) $submission->id : 0);
        $mform->addElement(
            'static',
            'assignsubmission_gear_host',
            get_string('submissionlabel', 'assignsubmission_gear'),
            html_writer::div('', 'assignsubmission_gear_container', [
                'id' => $hostid,
                'data-settings' => json_encode([
                    'model' => (string) ($this->get_config('model') ?: 'library:mechanical_gearbox.glb'),
                    'clip' => (string) $this->get_config('clip'),
                ]),
            ])
        );
        $PAGE->requires->js_call_amd('assignsubmission_gear/editor', 'initEditor', [$hostid, self::FIELD]);
        return true;
    }

    /**
     * Save the student's submission.
     *
     * @param stdClass $submission
     * @param stdClass $data
     * @return bool
     */
    public function save(stdClass $submission, stdClass $data) {
        global $DB;
        $raw = (string) ($data->{self::FIELD} ?? '');
        [$payload, $count] = $this->parse_payload($raw);
        $existing = $this->get_record((int) $submission->id);
        if ($existing) {
            $existing->payload = $payload;
            $existing->summarycount = $count;
            return $DB->update_record('assignsubmission_gear', $existing);
        }
        $rec = (object) [
            'assignment' => (int) $this->assignment->get_instance()->id,
            'submission' => (int) $submission->id,
            'payload' => $payload,
            'summarycount' => $count,
        ];
        return $DB->insert_record('assignsubmission_gear', $rec) > 0;
    }

    /**
     * Short summary in the grading table (links to the full interactive view).
     *
     * @param stdClass $submission
     * @param bool $showviewlink
     * @return string
     */
    public function view_summary(stdClass $submission, &$showviewlink) {
        $rec = $this->get_record((int) $submission->id);
        if (!$rec || empty($rec->payload) || (int) $rec->summarycount === 0) {
            return '';
        }
        $showviewlink = true;
        return get_string('summarycount', 'assignsubmission_gear', (int) $rec->summarycount);
    }

    /**
     * Full interactive view for the teacher (in Grader) and the student.
     *
     * @param stdClass $submission
     * @return string
     */
    public function view(stdClass $submission) {
        global $PAGE;
        $rec = $this->get_record((int) $submission->id);
        if (!$rec || empty($rec->payload)) {
            return '';
        }
        $hostid = 'assignsubmission_gear_view_' . (int) $submission->id;
        $PAGE->requires->js_call_amd('assignsubmission_gear/editor', 'initViewer', [$hostid]);
        return html_writer::div('', 'assignsubmission_gear_container', [
                'id' => $hostid,
                'data-payload' => (string) $rec->payload,
            ]);
    }

    /**
     * Whether the submission is empty.
     *
     * @param stdClass $submission
     * @return bool
     */
    public function is_empty(stdClass $submission) {
        $rec = $this->get_record((int) $submission->id);
        return !$rec || empty($rec->payload) || (int) $rec->summarycount === 0;
    }

    /**
     * Copy submission data to a new attempt.
     *
     * @param stdClass $sourcesubmission
     * @param stdClass $destsubmission
     * @return bool
     */
    public function copy_submission(stdClass $sourcesubmission, stdClass $destsubmission) {
        global $DB;
        $rec = $this->get_record((int) $sourcesubmission->id);
        if ($rec) {
            unset($rec->id);
            $rec->submission = (int) $destsubmission->id;
            $DB->insert_record('assignsubmission_gear', $rec);
        }
        return true;
    }

    /**
     * Remove a single submission record.
     *
     * @param stdClass $submission
     * @return bool
     */
    public function remove(stdClass $submission) {
        global $DB;
        $DB->delete_records('assignsubmission_gear', ['submission' => (int) $submission->id]);
        return true;
    }

    /**
     * Delete all records when the assignment instance is deleted.
     *
     * @return bool
     */
    public function delete_instance() {
        global $DB;
        $DB->delete_records('assignsubmission_gear', ['assignment' => (int) $this->assignment->get_instance()->id]);
        return true;
    }
}
