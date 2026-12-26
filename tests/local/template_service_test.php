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

namespace mod_confcheckin\local;

use advanced_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for template_service and template_transfer: saving, embedding pictures, export and import.
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(template_service::class)]
#[CoversClass(template_transfer::class)]
final class template_service_test extends advanced_testcase {
    /** @var string A one-pixel PNG. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    /**
     * An activity with ticket types.
     *
     * @param string[] $types Marker texts by ticket type name
     * @return array{0: \stdClass, 1: array<string, int>} The instance record, and type ids by name
     */
    private function create_activity(array $types): array {
        global $DB;

        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $module = $this->getDataGenerator()->create_module('confcheckin', ['course' => $course->id]);
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_confcheckin');
        $ids = [];
        foreach ($types as $name => $marker) {
            $ids[$name] = (int) $generator->create_tickettype(['confcheckin' => $module->id, 'name' => $name])->id;
            $DB->set_field('confcheckin_tickettype', 'markertext', $marker, ['id' => $ids[$name]]);
        }
        return [$DB->get_record('confcheckin', ['id' => $module->id], '*', MUST_EXIST), $ids];
    }

    /**
     * Template fields.
     *
     * @param string $content The HTML
     * @return array
     */
    private static function fields(string $content): array {
        return [
            'content' => $content, 'presentationinfoformat' => '<b>{title}</b>', 'pagesize' => 'hagaki', 'pagemargin' => 0,
            'bleed' => 5,
        ];
    }

    /**
     * A save based on an old copy is refused and changes nothing, even within the same second.
     */
    public function test_save_refuses_an_outdated_change(): void {
        $this->resetAfterTest();
        [$confcheckin] = $this->create_activity([]);
        $id = (int) $confcheckin->id;

        $first = template_service::get($id, 'badge');
        $this->assertFalse($first['saved']);
        template_service::save($id, 'badge', self::fields('<p>One</p>'), $first['hash']);
        $second = template_service::get($id, 'badge');
        $this->assertTrue($second['saved']);
        $this->assertSame(['<p>One</p>', 'hagaki', 0, 5], [
            $second['content'], $second['pagesize'], $second['pagemargin'], $second['bleed'],
        ]);

        try {
            template_service::save($id, 'badge', self::fields('<p>Two</p>'), $first['hash']);
            $this->fail('An outdated change was saved.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:templatechanged', $e->errorcode);
        }
        $this->assertSame('<p>One</p>', template_service::get($id, 'badge')['content']);
    }

    /**
     * Page settings outside their limits are refused.
     */
    public function test_save_checks_page_settings(): void {
        $this->resetAfterTest();
        [$confcheckin] = $this->create_activity([]);

        foreach ([['pagesize' => 'letter'], ['pagemargin' => 34], ['pagemargin' => -1], ['bleed' => 4]] as $wrong) {
            try {
                template_service::save((int) $confcheckin->id, 'badge', $wrong + self::fields('<p>x</p>'));
                $this->fail('Saved with ' . json_encode($wrong));
            } catch (\moodle_exception $e) {
                $this->assertSame('error:templatesettings', $e->errorcode);
            }
        }
        $this->assertFalse(template_service::get((int) $confcheckin->id, 'badge')['saved']);
    }

    /**
     * Pictures the editor uploaded go into the template; a file that is no picture is named.
     */
    public function test_draft_images_are_embedded(): void {
        global $CFG, $USER;

        $this->resetAfterTest();
        $this->setAdminUser();
        $draftid = file_get_unused_draft_itemid();
        $context = \context_user::instance($USER->id);
        foreach (['my logo.png' => base64_decode(self::PNG), 'evil.png' => '<svg onload="alert(1)"/>'] as $name => $bytes) {
            get_file_storage()->create_file_from_string([
                'contextid' => $context->id, 'component' => 'user', 'filearea' => 'draft', 'itemid' => $draftid,
                'filepath' => '/', 'filename' => $name,
            ], $bytes);
        }
        $url = "{$CFG->wwwroot}/draftfile.php/{$context->id}/user/draft/{$draftid}/";

        [$html, $refused] = template_service::embed_draft_images(
            '<img src="' . $url . 'my%20logo.png" width="20mm" height="10mm" alt=""><img src="' . $url . 'evil.png">',
            $draftid
        );
        $this->assertStringContainsString(
            '<img src="data:image/png;base64,' . self::PNG . '" width="20mm" height="10mm" alt="">',
            $html
        );
        $this->assertSame(['evil.png'], $refused);
        $this->assertStringNotContainsString('svg', $html);
    }

    /**
     * What would not print is named: unknown placeholders, other activities' ticket types, images.
     */
    public function test_warnings(): void {
        $this->resetAfterTest();
        [$confcheckin, $ids] = $this->create_activity(['Attendee' => '']);

        $fine = '[[fullname]] [[ifpresenter]][[presentationinfo]][[/ifpresenter]] [[ticket_symbol_' . $ids['Attendee'] . ']]'
            . '<img src="data:image/png;base64,' . self::PNG . '">';
        $this->assertSame([], template_service::warnings($confcheckin, $fine));

        $warnings = template_service::warnings(
            $confcheckin,
            $fine . '[[nosuch]] [[ticket_symbol_999999]] <img src="https://elsewhere.example.com/a.png">'
        );
        $this->assertCount(2, $warnings);
        $this->assertStringContainsString('nosuch, ticket_symbol_999999', $warnings[0]);
        $this->assertStringContainsString('1', $warnings[1]);
    }

    /**
     * Templates exported from one activity print the same in another whose ticket types have other
     * ids: matched by name, then by marker text; one with no match loses its marker.
     */
    public function test_export_and_import(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        [$from, $old] = $this->create_activity(['Attendee' => 'A', 'Dinner' => 'Party', 'Guest' => 'G']);
        [$to, $new] = $this->create_activity(['Attendee' => 'x', 'Reception' => 'Party']);

        $content = '<table width="100%%"><tr><td height="80.7mm" width="81.82%%">'
            . '<img src="data:image/png;base64,' . self::PNG . '" width="20mm" height="10mm" alt="" />'
            . '[%s][%s][%s] [[fullname]]</td></tr></table>';
        $symbol = static fn (int $id): string => "[[ticket_symbol_{$id}]]";
        template_service::save((int) $from->id, 'badge', self::fields(
            sprintf($content, $symbol($old['Attendee']), $symbol($old['Dinner']), $symbol($old['Guest']))
        ));

        $parsed = template_transfer::parse(template_transfer::export($from));
        $this->assertSame(pdf_generator::VALID_TYPES, array_keys($parsed['templates']));
        $map = template_transfer::match_types((int) $to->id, $parsed['tickettypes']);
        $this->assertSame(
            [$old['Attendee'] => $new['Attendee'], $old['Dinner'] => $new['Reception'], $old['Guest'] => 0],
            $map
        );

        $this->assertSame(['badge'], template_transfer::import($to, $parsed, ['badge'], $map));
        $badge = template_service::get((int) $to->id, 'badge');
        $this->assertSame(
            sprintf($content, $symbol($new['Attendee']), $symbol($new['Reception']), ''),
            $badge['content']
        );
        $this->assertSame(['<b>{title}</b>', 'hagaki', 0, 5], [
            $badge['presentationinfoformat'], $badge['pagesize'], $badge['pagemargin'], $badge['bleed'],
        ]);
        $this->assertFalse(template_service::get((int) $to->id, 'ticket')['saved']);

        // Another activity's ticket type is refused, and nothing is saved.
        try {
            template_transfer::import($to, $parsed, ['ticket'], [$old['Attendee'] => $old['Attendee']]);
            $this->fail('Another activity\'s ticket type was accepted.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:invalidtickettype', $e->errorcode);
        }
        $this->assertFalse(template_service::get((int) $to->id, 'ticket')['saved']);
    }

    /**
     * An imported file is untrusted: script goes, other sites' delimiters are translated, and a file
     * that is something else is refused.
     */
    public function test_parse_does_not_trust_the_file(): void {
        $this->resetAfterTest();
        $file = json_decode(file_get_contents(__DIR__ . '/../fixtures/templates.json'), true);

        $file['delimiterstart'] = '{{';
        $file['delimiterend'] = '}}';
        $file['templates']['ticket']['content'] = '<p onclick="alert(1)">{{fullname}}</p><script>alert(2)</script>'
            . '<img src="data:image/svg+xml;base64,PHN2Zy8+">';
        $content = template_transfer::parse(json_encode($file))['templates']['ticket']['content'];
        $this->assertStringContainsString('[[fullname]]', $content);
        foreach (['onclick', 'script', 'svg'] as $bad) {
            $this->assertStringNotContainsString($bad, $content);
        }

        $wrong = [
            'error:templatefile' => ['not json', '{"format":"other"}', json_encode(['templates' => ['badge' => 'x']] + $file)],
            'error:templatefileversion' => [json_encode(['formatversion' => 2] + $file)],
        ];
        $file['templates']['badge']['bleed'] = 77;
        $wrong['error:templatesettings'] = [json_encode($file)];
        foreach ($wrong as $error => $contents) {
            foreach ($contents as $json) {
                try {
                    template_transfer::parse($json);
                    $this->fail('Accepted: ' . substr($json, 0, 40));
                } catch (\moodle_exception $e) {
                    $this->assertSame($error, $e->errorcode);
                }
            }
        }
    }

    /**
     * The names of the attributes a browser would give the elements of some HTML.
     *
     * @param string $html
     * @return string[]
     */
    private static function attributes(string $html): array {
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>');
        $names = [];
        foreach ((new \DOMXPath($document))->query('//body//@*') as $attribute) {
            $names[] = $attribute->nodeName;
        }
        return array_values(array_unique($names));
    }

    /**
     * A kept image inside another tag's attribute cannot end that attribute (security review,
     * 2026-12-26: it gave the tag an event handler), and images and page breaks in the text stay.
     */
    public function test_clean_html_keeps_nothing_inside_a_tag(): void {
        $attack = '<p title=\'javascript:alert(document.domain)//<img src="data:image/png;base64,/onmouseover=location=title//">'
            . '\'>hover me</p>';
        $clean = template_service::clean_html($attack);
        $this->assertStringContainsString('hover me', $clean);
        // Not read back with DOMDocument: unlike a browser, it does not start an attribute after a "/".
        $this->assertStringNotContainsString('onmouseover', $clean);

        $break = template_service::clean_html('<p title=\'a<br pagebreak="true" />b\'>text</p>');
        $this->assertStringNotContainsString('pagebreak', $break);

        $good = '<p>a &gt; b <img src="data:image/png;base64,iVBORw0KGgo=" width="20mm" alt="" /></p>'
            . '<br pagebreak="true" /><p>c</p>';
        $this->assertSame($good, template_service::clean_html($good));
    }

    /**
     * A file's delimiters are swapped before its HTML is cleaned, so they cannot take the HTML apart
     * afterwards (security review, 2026-12-26), and delimiters this site would not accept are refused.
     */
    public function test_parse_cleans_after_changing_delimiters(): void {
        $this->resetAfterTest();
        $file = json_decode(file_get_contents(__DIR__ . '/../fixtures/templates.json'), true);
        $file['delimiterstart'] = '"';
        $file['delimiterend'] = '+';
        $file['templates']['ticket']['content'] = '<p title="x+ onmouseover=alert(document.domain) y">hover me</p>';
        $content = template_transfer::parse(json_encode($file))['templates']['ticket']['content'];
        $this->assertStringContainsString('hover me', $content);
        $this->assertNotContains('onmouseover', self::attributes($content));

        $file['delimiterstart'] = 'too long to be one';
        $this->expectExceptionMessage(get_string('error:templatefile', 'confcheckin'));
        template_transfer::parse(json_encode($file));
    }
}
