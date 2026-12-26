<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace mod_confcheckin\local;

use advanced_testcase;
use core_courseformat\formatactions;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the promo code report's data.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(promo_report::class)]
final class promo_report_test extends advanced_testcase {
    /**
     * Each redemption with its code and sponsor, only of this activity, only the viewer's groups;
     * a deleted code leaves the person in the list; a copied activity keeps the sponsor.
     */
    public function test_redemptions(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $plugin = $this->getDataGenerator()->get_plugin_generator('mod_confcheckin');
        $setup = function () use ($DB, $plugin): array {
            [$cm, , $teacher, $a, $b] = $plugin->create_separate_groups_fixture('mod/confcheckin:viewreport');
            foreach ([[$a, 'ACME-STAFF', 'Acme'], [$b, 'BETA-GUEST', 'Beta']] as [$ticket, $code, $sponsor]) {
                $codeid = $DB->insert_record('confcheckin_promocode', (object) [
                    'confcheckin' => $cm->instance, 'code' => $code, 'tickettypeid' => $ticket->tickettypeid,
                    'sponsor' => $sponsor, 'timesused' => 1, 'timecreated' => time(),
                ]);
                $DB->update_record('confcheckin_ticket', (object) [
                    'id' => $ticket->id, 'origin' => 'promo', 'promocodeid' => $codeid,
                ]);
            }
            return [$cm, $teacher, $a, $b];
        };
        $setup();
        [$cm, $teacher, $a, $b] = $setup();

        $all = promo_report::redemptions($cm, (int) get_admin()->id);
        $this->assertEqualsCanonicalizing([(int) $a->id, (int) $b->id], array_keys($all));
        $this->assertSame(['ACME-STAFF', 'Acme', 'Conference'], [
            $all[$a->id]->code, $all[$a->id]->sponsor, $all[$a->id]->typename,
        ]);
        $this->assertSame([(int) $a->id], array_keys(promo_report::redemptions($cm, (int) $teacher->id)));

        $copy = formatactions::cm((int) $cm->course)->duplicate((int) $cm->id);
        $this->assertEqualsCanonicalizing(
            ['Acme', 'Beta'],
            $DB->get_fieldset_select('confcheckin_promocode', 'sponsor', 'confcheckin = ?', [$copy->instance])
        );

        $DB->delete_records('confcheckin_promocode', ['confcheckin' => $cm->instance]);
        $all = promo_report::redemptions($cm, (int) get_admin()->id);
        $this->assertCount(2, $all);
        $this->assertNull($all[$a->id]->code);
    }
}
