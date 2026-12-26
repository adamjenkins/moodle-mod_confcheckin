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

declare(strict_types=1);

namespace mod_confcheckin;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Tests for the capability declarations in db/access.php.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversNothing]
final class access_test extends advanced_testcase {
    /**
     * Every capability that shows or changes other users' personal data carries
     * RISK_PERSONAL, so the role pages warn about it (preflight 7j, 2026-12-05:
     * scancheckin had no risk flag, though a scanner sees holders' names and changes
     * their check-in state).
     */
    public function test_personal_data_capabilities_are_flagged(): void {
        $capabilities = ['mod/confcheckin:scancheckin', 'mod/confcheckin:downloadbadges', 'mod/confcheckin:overridereceipt'];
        foreach ($capabilities as $capability) {
            $info = get_capability_info($capability);
            $this->assertNotNull($info, $capability);
            $this->assertSame(RISK_PERSONAL, ((int) $info->riskbitmask) & RISK_PERSONAL, $capability);
        }
    }
}
