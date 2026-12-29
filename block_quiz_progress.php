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
 * Quiz progress block main class.
 *
 * @package    block_quiz_progress
 * @copyright  2010 Valery Fremaux (valery.fremaux@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// Abusive PSR12 rule : adds useless spaces in string concatenation.
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceBefore
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceAfter
// phpcs:disable moodle.Commenting.ValidTags.Invalid

global $PAGE;

/**
 * Block quiz progress class.
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
 */
class block_quiz_progress extends block_base {

    /**
     * Standard initialization.
     */
    public function init() {

        $this->title = get_string('blockname', 'block_quiz_progress');
    }

    /**
     * Where the block can be added.
     * @return array
     */
    public function applicable_formats() {
        return ['course' => true, 'mod-quiz' => true];
    }

    /**
     * Tells if the block has global settings.
     * @return bool
     */
    public function has_config() {
        return true;
    }

    /**
     * Block content.
     * @return mixed
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     * @SuppressWarnings(PHPMD.NPathComplexity)
     * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
     */
    public function get_content() {
        global $USER, $CFG, $COURSE, $DB;

        if ($this->content !== null) {
            return $this->content;
        }

        $this->content = new stdClass;
        $this->content->text = '';
        $this->content->footer = '';

        if (empty($this->instance)) {
            return $this->content;
        }

        if (!isset($this->config)) {
            $this->config = new StdClass();
        }

        // Preconfigures the quiz type to default standard quiz.
        if (empty($this->config->quiztype)) {
            $this->config->quiztype = $DB->get_field('modules', 'id', ['name' => 'quiz']);
            $this->instance_config_commit();
        }

        if (empty($this->config->graphtype)) {
            $this->config->graphtype = 'bar';
            $this->instance_config_commit();
        }

        if (empty($this->config->width)) {
            $this->config->width = 550;
            $this->instance_config_commit();
        }

        if (empty($this->config->height)) {
            $this->config->height = 350;
            $this->instance_config_commit();
        }

        $quiztypename = $DB->get_field('modules', 'name', ['id' => $this->config->quiztype]);

        // Preconfigures the block if possible.
        if (empty($this->config->quizid)) {
            // How many instances do we have ?
            $qinstances = $DB->count_records($quiztypename, ['course' => $COURSE->id]);
            if ($qinstances == 0) {
                $this->content->text .= '<span class="error">'.get_string('errornoquiz', 'block_quiz_progress').'</span>';
                return $this->content;
            } else if ($qinstances == 1) {
                $this->config->quizid = $DB->get_field($quiztypename, 'id', ['course' => $COURSE->id]);
                $this->instance_config_commit();
            } else {
                $this->content->text .= '<span class="error">'.get_string('errornoquizselected', 'block_quiz_progress').'</span>';
                return $this->content;
            }
        }

        $cm = $DB->get_record('course_modules', ['module' => $this->config->quiztype, 'instance' => $this->config->quizid]);
        if (!$cm) {
            $this->content->text = get_string('errornonexistantcoursemodule', 'block_quiz_progress');
            return $this->content;
        }

        // Get the quiz record.
        $quiz = $DB->get_record($quiztypename, ['id' => $this->config->quizid]);
        if (empty($quiz)) {
            $this->content->text = get_string('erroremptyquizrecord', 'block_quiz_progress');
            return $this->content;
        }

        if (empty($quiz->sumgrades)) {
            $this->content->text = get_string('errornoquestions', 'block_quiz_progress');
            return $this->content;
        }

        // Get the grades for this quiz.
        $select = " {$quiztypename} = ? AND timefinish != 0 AND userid = ? ";
        $params = [$this->config->quizid, $USER->id];
        $fields = 'id, sumgrades, timefinish';
        $attemptgrades = $DB->get_records_select($quiztypename.'_attempts', $select, $params, 'timefinish ASC', $fields);

        if (empty($attemptgrades)) {
            // No grades, sorry.
            // The block will hide itself in this case.
            $this->content->text .= "<span class=\"notify\">".get_string('noresultsyet', 'block_quiz_progress')."</span>";
            return $this->content;
        }

        $data = [];
        foreach ($attemptgrades as $attemptgrade) {
            // Take grades ranged to 100.
            $data[$attemptgrade->timefinish] = $attemptgrade->sumgrades / $quiz->sumgrades * 100;
        }

        $dataset = [];
        if (!empty($data)) {
            $dataset[0] = array_keys($data);
            $dataset[1] = array_values($data);
        }

        $this->content->text .= "<link rel=\"stylesheet\" type=\"text/css\" ";
        $this->content->text .= "href=\"{$CFG->wwwroot}/blocks/quiz_progress/js/jqplot/jquery.jqplot.css\" />";
        $this->content->text .= "
        <style type=\"text/css\" media=\"screen\">
        .jqplot-axis {
            font-size: 0.85em;
        }
        .jqplot-point-label {
            border: 1.5px solid #aaaaaa;
            padding: 1px 3px;
            background-color: #eeccdd;
        }
        </style>";

        if ($this->config->graphtype == 'time') {
            $this->jqplot_print_timecurve_graph(
                $this->content,
                $dataset,
                get_string('quizprogress', 'block_quiz_progress'),
                'quizprogress_'.$this->config->quizid,
                $this->config->width,
                $this->config->height
            );
        } else {
            $this->jqplot_print_bargraph(
                $this->content,
                $dataset,
                get_string('quizprogress', 'block_quiz_progress'),
                'quizprogress_'.$this->config->quizid,
                $this->config->width,
                $this->config->height
            );
        }

        return $this->content;
    }

    /**
     * Tells if several instances are allowed on a page.
     * @return bool
     */
    public function instance_allow_multiple() {
        return true;
    }

    /**
     * Print jqplot rawline.
     * @param object $data
     * @param string $varname
     * @param mixed $return
     * @param mixed $xfactor
     * @return mixed
     */
    public function print_jqplot_rawline(&$data, $varname, $return = false, $xfactor = 1) {
        $str = "$varname = ";

        foreach ($data as $x => $y) {
            $points[] = "[".($x * $xfactor).",$y]";
        }
        $str .= '['.implode(',', $points).']';
        $str .= ';';
        if (!$return) {
            echo $str;
        }
        return $str;
    }

    /**
     * Print jqplot barline.
     * @param object $data
     * @param string $varname
     * @param mixed $return
     * @return mixed
     */
    public function print_jqplot_barline(&$data, $varname, $return = false) {

        $str = "$varname = ";

        $i = 1;
        foreach ($data as $datum) {
            $points[] = '['.$i.','.$datum.']';
            $i++;
        }
        $str .= '['.implode(',', $points).']';
        $str .= ';';
        if (!$return) {
            echo $str;
        }
        return $str;
    }

    /**
     * Jqplot print timecurve graph.
     * @param mixed $content
     * @param object $data
     * @param string $title
     * @param int $htmlid
     * @param mixed $plotwidth
     * @param mixed $plotheight
     */
    public function jqplot_print_timecurve_graph(&$content, &$data, $title, $htmlid, $plotwidth = 550, $plotheight = 350) {
        global $PLOTID;
        static $instance = 0;

        $htmlid = $htmlid.'_'.$instance;
        $instance++;

        $style = 'margin-top:20px; margin-left:20px; width:'.$plotwidth.'px; height:'.$plotheight.'px;';
        $content->text .= '<div id="'.$htmlid.'" style="'.$style.'"></div>';
        $content->text .= '<script type="text/javascript">';

        $title = addslashes($title);

        // Make curves from each x, yi pair and print them to Javscript.
        $xserie = $data[0];
        $seriescount = count($data);
        for ($i = 1; $i < $seriescount; $i++) {
            $yserie = $data[$i];
            $curvedata = array_combine($xserie, $yserie);
            $content->text .= $this->print_jqplot_rawline($curvedata, 'data'.$PLOTID.'_'.$i, true, 1000);
            $content->text .= "\n";
        }

        $content->text .= "
            $.jqplot.config.enablePlugins = true;

            yticks = [0, 10, 20, 30, 40, 50, 60, 70, 80, 90, 100];

            plot{$PLOTID}_{$instance} = $.jqplot(
                '{$htmlid}',
                [data{$PLOTID}_1],
                {
                    title: '{$title}',
                    axes: {
                        xaxis: {
                            renderer: $.jqplot.DateAxisRenderer,
                            numberTicks: 7
                       },
                        yaxis: {
                        ticks:yticks
                        }
                },
                series:[
                    {lineWidth:3, color:'#0000E0', showMarker:true}]
                }
            );
        ";
        $content->text .= "</script>";

        $PLOTID++;
    }

    /**
     * Jqplot print bargraph.
     * @param mixed $content
     * @param object $data
     * @param string $title
     * @param int $htmlid
     * @param mixed $plotwidth
     * @param mixed $plotheigth
     */
    public function jqplot_print_bargraph(&$content, &$data, $title, $htmlid, $plotwidth = 550, $plotheigth = 350) {
        global $PLOTID;
        static $instance = 0;

        $htmlid = $htmlid.'_'.$instance;
        $instance++;

        $style = "margin-top:20px; margin-left:20px; width:{$plotwidth}px; height:{$plotheigth}px;";
        $content->text .= "<center><div id=\"$htmlid\" style=\"$style\"></div></center>";
        $content->text .= "<script type=\"text/javascript\">\n";

        $curvedata = $data[1];
        $content->text .= $this->print_jqplot_barline($curvedata, 'data'.$PLOTID.'_1', true);

        $labels = [];
        foreach ($data[0] as $datum) {
            $labels[] = userdate($datum);
        }
        $labellist = "'".implode("','", $labels)."'";

        $title = addslashes($title);

        $content->text .= "
            $.jqplot.config.enablePlugins = true;

            yticks = [0, 10, 20, 30, 40, 50, 60, 70, 80, 90, 100];

            plot{$PLOTID}_{$instance} = $.jqplot(
                '{$htmlid}',
                [data{$PLOTID}_1],
                {
                    title:'{$title}',
                    seriesDefaults: {renderer: $.jqplot.BarRenderer},
                    series:[
                        {pointLabels:{labels:[$labellist]}}
                    ],
                    axes:{
                        xaxis:{renderer:$.jqplot.CategoryAxisRenderer},
                        yaxis:{ticks:yticks,padMax:1.3}
                    }
                }
            );
        ";
        $content->text .= "</script>";

         $PLOTID++;
    }

    /**
     * Get required javascript.
     */
    public function get_required_javascript() {
        global $PAGE;

        parent::get_required_javascript();

        $PAGE->requires->jquery_plugin('jqplotjquery', 'local_aplplot');
        $PAGE->requires->jquery_plugin('jqplot', 'local_aplplot');
    }

}
