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

namespace mod_confcheckin\table;

use core_table\flexible_table;

/**
 * A core flexible_table whose rows are built in PHP and sorted in PHP.
 *
 * Every table of this plugin is sortable by clicking its column headers, in both
 * directions (owner, 2026-12-05: "If I don't ask and it's got a table, make the table
 * sortable"). The rows come from several queries combined in PHP (enrolled users with
 * their tickets, ticket types with their groups and enrolment methods), not from one SQL
 * result a table_sql could order, so the table keeps the rows and sorts them itself by
 * the sort columns core's flexible_table chose: the header links, the toggling of the
 * direction, the multi-column order and the saved preference (flextable_<uniqueid>) are
 * all core's. With no sort chosen the rows keep the order they were added in, which is
 * each page's own default (ticket types: their manual sort order).
 *
 * Each row carries a sort value per column. A column without one sorts by the plain text
 * of its cell; numbers, dates and yes/no columns pass their raw value instead, so they
 * sort as numbers and not as formatted text. A null value sorts after every other value
 * in ascending order.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class array_table extends flexible_table {
    /**
     * Every table of the plugin, by its uniqueid. Each keeps its sort in the user
     * preference flextable_<uniqueid>, which the privacy provider declares and exports
     * and db/uninstall.php deletes.
     */
    public const TABLES = [
        'report'          => 'mod_confcheckin-report',
        'tickettypes'     => 'mod_confcheckin-tickettypes',
        'categories'      => 'mod_confcheckin-categories',
        'promocodes'      => 'mod_confcheckin-promocodes',
        'orphanedtickets' => 'mod_confcheckin-orphanedtickets',
        'mytickets'       => 'mod_confcheckin-mytickets',
        'index'           => 'mod_confcheckin-index',
        'checkpoints'     => 'mod_confcheckin-checkpoints',
        'checkpointadmitted'   => 'mod_confcheckin-checkpointadmitted',
        'checkpointnotyet'     => 'mod_confcheckin-checkpointnotyet',
        'checkpointturnedaway' => 'mod_confcheckin-checkpointturnedaway',
        'sponsors'             => 'mod_confcheckin-sponsors',
        'sponsorgrants'        => 'mod_confcheckin-sponsorgrants',
        'receiptamounts'       => 'mod_confcheckin-receiptamounts',
        'ticketsummary'        => 'mod_confcheckin-ticketsummary',
        'skippedgrants'        => 'mod_confcheckin-skippedgrants',
        'promoreport'          => 'mod_confcheckin-promoreport',
    ];

    /** @var array[] The rows, each ['cells' => column => html, 'sort' => column => value]. */
    protected array $rows = [];

    /**
     * Defines the columns. Call setup() afterwards, as with any flexible_table.
     *
     * @param string $uniqueid The table's id, also the name of its sort preference
     * @param \moodle_url $baseurl The page the header links return to
     * @param array $columns Column name => header text
     * @param string[] $nosorting Columns that are not sortable (checkboxes, actions, images)
     * @param string $class Extra CSS classes for the table
     */
    public function __construct(string $uniqueid, \moodle_url $baseurl, array $columns, array $nosorting = [], string $class = '') {
        parent::__construct($uniqueid);
        $this->define_columns(array_keys($columns));
        $this->define_headers(array_values($columns));
        $this->define_baseurl($baseurl);
        $this->sortable(true);
        foreach ($nosorting as $column) {
            $this->no_sorting($column);
        }
        $this->collapsible(false);
        $this->is_persistent(true);
        $this->set_attribute('class', trim('generaltable ' . $class));
    }

    /**
     * Adds one row.
     *
     * @param array $cells Column name => cell HTML
     * @param array $sortvalues Column name => raw sort value, for the columns that do not
     *     sort by their text (numbers, times, booleans, user name fields)
     * @return void
     */
    public function add_sortable_row(array $cells, array $sortvalues = []): void {
        $this->rows[] = ['cells' => $cells, 'sort' => $sortvalues];
    }

    /**
     * The value a row sorts by in one column.
     *
     * @param array $row One stored row
     * @param string $column The column name (or a user name field of a fullname column)
     * @return mixed
     */
    protected static function sort_value(array $row, string $column) {
        if (array_key_exists($column, $row['sort'])) {
            return $row['sort'][$column];
        }
        if (array_key_exists($column, $row['cells'])) {
            return trim(html_entity_decode(strip_tags((string) $row['cells'][$column]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        return null;
    }

    /**
     * Compares two sort values: numbers as numbers, text in natural order ignoring case,
     * null after everything else.
     *
     * @param mixed $a
     * @param mixed $b
     * @return int
     */
    public static function compare_values($a, $b): int {
        if ($a === null || $a === '' || $b === null || $b === '') {
            return ($a === null || $a === '') <=> ($b === null || $b === '');
        }
        if ((is_int($a) || is_float($a)) && (is_int($b) || is_float($b))) {
            return $a <=> $b;
        }
        return strnatcmp(\core_text::strtolower((string) $a), \core_text::strtolower((string) $b));
    }

    /**
     * The rows' cells in display order: sorted by the chosen sort columns, else as added.
     *
     * @return array[] Column name => cell HTML, per row
     */
    public function get_sorted_rows(): array {
        $sortcolumns = $this->get_sort_columns();
        $rows = $this->rows;
        if ($sortcolumns) {
            // PHP's sort is stable, so rows that tie keep the page's default order.
            usort($rows, function (array $a, array $b) use ($sortcolumns): int {
                foreach ($sortcolumns as $column => $direction) {
                    $va = static::sort_value($a, $column);
                    $vb = static::sort_value($b, $column);
                    // Empty values stay last whichever the direction.
                    $aempty = $va === null || $va === '';
                    $bempty = $vb === null || $vb === '';
                    if ($aempty !== $bempty) {
                        return $aempty <=> $bempty;
                    }
                    $result = static::compare_values($va, $vb);
                    if ($result !== 0) {
                        return $direction == SORT_DESC ? -$result : $result;
                    }
                }
                return 0;
            });
        }
        return array_map(fn(array $row): array => $row['cells'], $rows);
    }

    /**
     * Prints the table with its rows in display order.
     *
     * @return void
     */
    public function print_table(): void {
        foreach ($this->get_sorted_rows() as $cells) {
            $row = [];
            foreach (array_keys($this->columns) as $column) {
                $row[] = $cells[$column] ?? '';
            }
            $this->add_data($row);
        }
        $this->finish_output();
    }

    /**
     * The names of the user preferences the plugin's tables keep their sort in.
     *
     * @return string[] Table key => preference name
     */
    public static function preference_names(): array {
        return array_map(fn(string $uniqueid): string => 'flextable_' . $uniqueid, self::TABLES);
    }

    /**
     * One of the plugin's tables with its columns defined, by its key in TABLES.
     *
     * @param string $key A key of TABLES
     * @return array_table
     */
    public static function create(string $key): array_table {
        $url = new \moodle_url('/mod/confcheckin/index.php');
        return match ($key) {
            'report'          => new report_table($url, 0, true),
            'tickettypes'     => new tickettypes_table($url),
            'categories'      => new categories_table($url),
            'promocodes'      => new promocodes_table($url),
            'orphanedtickets' => new orphanedtickets_table($url),
            'mytickets'       => new mytickets_table($url),
            'index'           => new index_table($url),
            'checkpoints'     => new checkpoints_table($url),
            'checkpointadmitted'   => new checkpointreport_table($url, 'admitted', 0),
            'checkpointnotyet'     => new checkpointreport_table($url, 'notyet', 0),
            'checkpointturnedaway' => new checkpointreport_table($url, 'turnedaway', 0),
            'sponsors'             => new sponsors_table($url),
            'sponsorgrants'        => new sponsorgrants_table($url),
            'receiptamounts'       => new receiptamounts_table($url),
            'ticketsummary'        => new ticketsummary_table($url),
            'skippedgrants'        => new skippedgrants_table($url),
            'promoreport'          => new promoreport_table($url, 0),
        };
    }

    /**
     * The header text of each column.
     *
     * @return string[] Column name => header text
     */
    public function get_column_headers(): array {
        return array_combine(array_keys($this->columns), $this->headers);
    }

    /**
     * A count and the limit it counts towards, such as "23 / 50", or "23 / ∞" without a limit
     * (owner, 2026-12-26: "unlimited is a long word"). Screen readers get the word.
     *
     * @param int|null $count The count, or null to show the limit alone
     * @param int|string|null $limit The limit; null for none
     * @return string HTML
     */
    public static function limit(?int $count, $limit): string {
        $limithtml = $limit !== null
            ? (string) (int) $limit
            : \html_writer::span('∞', '', ['aria-hidden' => 'true'])
                . \html_writer::span(get_string('unlimited', 'confcheckin'), 'visually-hidden');
        return \html_writer::span(($count === null ? '' : $count . ' / ') . $limithtml, 'text-nowrap');
    }

    /**
     * The sort values of a user's name fields, for a "fullname" column: core's header for
     * it offers one sort link per name field (first name, last name).
     *
     * @param \stdClass $user A user record with the name fields
     * @return array Name field => value
     */
    protected static function name_sort_values(\stdClass $user): array {
        $values = ['fullname' => fullname($user)];
        foreach (\core_user\fields::get_name_fields() as $field) {
            $values[$field] = $user->$field ?? null;
        }
        return $values;
    }
}
