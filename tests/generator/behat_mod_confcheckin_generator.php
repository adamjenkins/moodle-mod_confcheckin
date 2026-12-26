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
 * Behat data generator for mod_confcheckin.
 *
 * @package    mod_confcheckin
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_confcheckin_generator extends behat_generator_base {
    /**
     * The entities a feature can create: ticket types, tickets, checkpoints, sponsors, the guest
     * tickets they give, and scans.
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'ticket types' => [
                'singular' => 'ticket type',
                'datagenerator' => 'tickettype',
                'required' => ['confcheckin', 'name'],
                'switchids' => ['confcheckin' => 'confcheckin'],
            ],
            'tickets' => [
                'singular' => 'ticket',
                'datagenerator' => 'ticket',
                'required' => ['tickettype', 'user'],
                'switchids' => ['tickettype' => 'tickettypeid', 'user' => 'userid'],
            ],
            'checkpoints' => [
                'singular' => 'checkpoint',
                'datagenerator' => 'checkpoint',
                'required' => ['confcheckin', 'name'],
                'switchids' => ['confcheckin' => 'confcheckin', 'tickettype' => 'tickettypeid'],
            ],
            'sponsors' => [
                'singular' => 'sponsor',
                'datagenerator' => 'sponsor',
                'required' => ['confcheckin', 'name', 'tickettype'],
                'switchids' => ['confcheckin' => 'confcheckin', 'tickettype' => 'tickettypeid', 'staff' => 'staffid'],
            ],
            'guest tickets' => [
                'singular' => 'guest ticket',
                'datagenerator' => 'guest_ticket',
                'required' => ['sponsor', 'user'],
                'switchids' => ['sponsor' => 'sponsorid', 'user' => 'userid'],
            ],
            'picture templates' => [
                'singular' => 'picture template',
                'datagenerator' => 'picture_template',
                'required' => ['confcheckin', 'templatetype'],
                'switchids' => ['confcheckin' => 'confcheckin'],
            ],
            'scans' => [
                'singular' => 'scan',
                'datagenerator' => 'scan',
                'required' => ['checkpoint', 'user'],
                'switchids' => ['checkpoint' => 'checkpointid', 'user' => 'userid'],
            ],
        ];
    }

    /**
     * The confcheckin instance id of an activity, from its idnumber or name.
     *
     * @param string $identifier The activity's idnumber or name
     * @return int
     */
    protected function get_confcheckin_id(string $identifier): int {
        $cm = $this->get_cm_by_activity_name('confcheckin', $identifier);
        return (int) $cm->instance;
    }

    /**
     * A ticket type's id, from its name.
     *
     * @param string $name The ticket type name
     * @return int
     */
    protected function get_tickettype_id(string $name): int {
        global $DB;
        return (int) $DB->get_field('confcheckin_tickettype', 'id', ['name' => $name], MUST_EXIST);
    }

    /**
     * A checkpoint's id, from its name.
     *
     * @param string $name The checkpoint name
     * @return int
     */
    protected function get_checkpoint_id(string $name): int {
        global $DB;
        return (int) $DB->get_field('confcheckin_checkpoint', 'id', ['name' => $name], MUST_EXIST);
    }

    /**
     * A sponsor's id, from its name.
     *
     * @param string $name The sponsor name
     * @return int
     */
    protected function get_sponsor_id(string $name): int {
        global $DB;
        return (int) $DB->get_field('confcheckin_sponsor', 'id', ['name' => $name], MUST_EXIST);
    }

    /**
     * The user id of a sponsor's staff member, from their username.
     *
     * @param string $username The username
     * @return int
     */
    protected function get_staff_id(string $username): int {
        return (int) $this->get_user_id($username);
    }
}
