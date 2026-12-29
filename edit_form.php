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

defined('MOODLE_INTERNAL') || die();

// Abusive PSR12 rule : adds useless spaces in string concatenation.
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceBefore
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceAfter

/**
 * minimalistic edit form
 *
 * @package   block_quiz_progress
 * @copyright 2013 Valery Fremaux <valery.fremaux@gmail.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once($CFG->libdir.'/formslib.php');

/**
 * Block quiz progress edit form class.
 */
class block_quiz_progress_edit_form extends block_edit_form {
    /**
     * Specific definition.
     * @param MoodleQuickForm $mform
     */
    protected function specific_definition($mform) {
        global $DB, $COURSE;

        $globalconfig = get_config('block_quiz_progress');

        $mform->addElement('header', 'configheader', get_string('blocksettings', 'block'));

        $quiztypestr = get_string('configquiztype', 'block_quiz_progress');

        if (empty($globalconfig->modules)) {
            set_config('modules', 'quiz', 'block_quiz_progress');
            $globalconfig->modules = 'quiz';
        }
        $quizmodules = explode(',', $globalconfig->modules);
        $options = [];
        foreach ($quizmodules as $qmname) {
            if ($quizmodule = $DB->get_record('modules', ['name' => $qmname])) {
                $options["$quizmodule->id"] = get_string('modulename', $qmname);
            }
        }

        $mform->addElement('select', 'config_quiztype', $quiztypestr, $options);

        $config = unserialize_object(base64_decode(@$this->block->instance->configdata));

        if (empty($config->quiztype)) {
            $config->quiztype = $DB->get_field('modules', 'id', ['name' => array_pop($quizmodules)]);
        }

        $quizidstr = get_string('configselectquiz', 'block_quiz_progress');
        $quiztype = $DB->get_record('modules', ['id' => $config->quiztype]);

        $quizzes = $DB->get_records($quiztype->name, ['course' => $COURSE->id], '', 'id, name');
        if (empty($quizzes)) {
            $noquizstr = get_string('config_no_quizzes_in_course', 'block_quiz_results');
            $mform->addElement('static', 'config_quizid_static', $quizidstr, $noquizstr);
            $mform->addElement('hidden', 'config_quizid', 0);
            $mform->setType('config_quizid', PARAM_INT);
        } else {
            $options = [];
            foreach ($quizzes as $quiz) {
                $cmidnumber = $DB->get_field('course_modules', 'idnumber', ['module' => $quiztype->id, 'instance' => $quiz->id]);
                $options[$quiz->id] = (empty($cmidnumber)) ? $quiz->name : $quiz->name.' ('.$cmidnumber.')';
            }
            $mform->addElement('select', 'config_quizid', $quizidstr, $options);
        }

        $graphtypestr = get_string('configgraphsize', 'block_quiz_progress');
        $options = ['bar' => get_string('bar', 'block_quiz_progress'), 'time' => get_string('time', 'block_quiz_progress')];
        $mform->addElement('select', 'config_graphtype', $graphtypestr, $options);

        $mform->addElement('text', 'config_width', get_string('width', 'block_quiz_progress'), ['size' => '4']);
        $mform->setType('config_width', PARAM_INT);

        $mform->addElement('text', 'config_height', get_string('height', 'block_quiz_progress'), ['size' => '4']);
        $mform->setType('config_height', PARAM_INT);

    }
}
