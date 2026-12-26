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

namespace mod_confcheckin\local;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the settings a new promo code starts with and for changing several codes at once.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(promocode_service::class)]
final class promocode_service_test extends advanced_testcase {
    /**
     * An activity with two ticket types.
     *
     * @return \stdClass
     */
    private function create_fixture(): \stdClass {
        $generator = $this->getDataGenerator();
        $plugin = $generator->get_plugin_generator('mod_confcheckin');
        $course = $generator->create_course(['summary' => '']);
        $f = new \stdClass();
        $f->id = (int) $generator->create_module('confcheckin', ['course' => $course->id])->id;
        $f->member = (int) $plugin->create_tickettype(['confcheckin' => $f->id, 'name' => 'Member'])->id;
        $f->student = (int) $plugin->create_tickettype(['confcheckin' => $f->id, 'name' => 'Student'])->id;
        return $f;
    }

    /**
     * Adds a promo code.
     *
     * @param \stdClass $f The fixture
     * @param string $code
     * @param int|null $timeexpires
     * @return int Its id
     */
    private function add_code(\stdClass $f, string $code, ?int $timeexpires = null): int {
        global $DB;
        return (int) $DB->insert_record('confcheckin_promocode', (object) [
            'confcheckin' => $f->id, 'code' => $code, 'tickettypeid' => $f->student, 'sponsor' => 'Acme', 'maxuses' => 3,
            'timesused' => 1, 'timeexpires' => $timeexpires, 'timecreated' => time(),
        ]);
    }

    /**
     * A new code starts with the last code's settings, of this activity, but not a date in the past.
     */
    public function test_defaults(): void {
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $this->assertSame([], promocode_service::defaults($f->id));
        $later = time() + WEEKSECS;
        $this->add_code($f, 'ONE', $later);
        $this->add_code($this->create_fixture(), 'OTHER');
        $this->assertEquals(
            ['code' => '', 'tickettypeid' => $f->student, 'sponsor' => 'Acme', 'maxuses' => 3, 'timeexpires' => $later],
            promocode_service::defaults($f->id)
        );
        $this->add_code($f, 'TWO', time() - WEEKSECS);
        $this->assertSame(0, promocode_service::defaults($f->id)['timeexpires']);
    }

    /**
     * Only what is asked for changes, on the chosen codes only.
     */
    public function test_update_many(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $date = time() + WEEKSECS;
        $one = $this->add_code($f, 'ONE', $date);
        $two = $this->add_code($f, 'TWO');
        $three = $this->add_code($f, 'THREE', $date);

        $this->assertSame(2, promocode_service::update_many($f->id, [$one, $two], $f->member, false, null));
        $this->assertSame(2, promocode_service::update_many($f->id, [$two, $three], null, true, $date + 1));
        $this->assertSame(1, promocode_service::update_many($f->id, [$one], null, true, null));
        $this->assertSame(0, promocode_service::update_many($f->id, [$one], null, false, null));
        $codes = $DB->get_records('confcheckin_promocode', ['confcheckin' => $f->id], 'id');
        $this->assertEquals([$f->member, $f->member, $f->student], array_column($codes, 'tickettypeid'));
        $this->assertEquals([null, $date + 1, $date + 1], array_column($codes, 'timeexpires'));
        $this->assertEquals([1, 1, 1], array_column($codes, 'timesused'));
    }

    /**
     * Codes and ticket types of another activity are refused, and nothing changes.
     */
    public function test_update_many_is_bound_to_the_activity(): void {
        global $DB;
        $this->resetAfterTest();
        $f = $this->create_fixture();
        $other = $this->create_fixture();
        $mine = $this->add_code($f, 'MINE');
        $theirs = $this->add_code($other, 'THEIRS');
        foreach ([[[$mine, $theirs], $f->member], [[$mine], $other->member]] as [$ids, $type]) {
            try {
                promocode_service::update_many($f->id, $ids, $type, true, null);
                $this->fail('Accepted');
            } catch (\moodle_exception $e) {
                $this->assertContains($e->errorcode, ['error:invalidpromocode', 'error:invalidtickettype']);
            }
        }
        $this->assertEquals($f->student, $DB->get_field('confcheckin_promocode', 'tickettypeid', ['id' => $mine]));
        $this->assertEquals($other->student, $DB->get_field('confcheckin_promocode', 'tickettypeid', ['id' => $theirs]));
    }
}
