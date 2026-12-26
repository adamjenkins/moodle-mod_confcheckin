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

/**
 * Renders a confcheckin_template (or a built-in fallback, if none has been
 * configured yet) to a PDF, via Moodle's own `pdf` wrapper around TCPDF
 * (lib/pdflib.php) -- the same library `mod_assign`/`mod_certificate`-style
 * plugins use, rather than a third-party dependency.
 *
 * build() returns the constructed \pdf object itself (not yet Output()), so a caller
 * can choose how to deliver it: 'D' (direct browser download, badge.php), 'S' (raw
 * string, for bundling several into one ZIP, badges.php), or 'I' (inline display).
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pdf_generator {
    /** @var string[] Template types this class knows how to render. */
    public const VALID_TYPES = ['badge', 'ticket', 'receipt', 'certificate'];

    /** @var string[] Image MIME types inline_images() lets through to TCPDF, as data: URIs. */
    public const INLINE_IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/gif'];

    /** @var int Largest remote template image inline_images() will fetch, in bytes. */
    private const MAX_REMOTE_IMAGE_BYTES = 5 * 1024 * 1024;

    /**
     * @var array<string, array{0: int, 1: int, 2: int}> Page sizes a template can print on (2026-12-14,
     * for the MoodleMoot Japan 2027 badges): key => [width mm, height mm, default margin mm]. Width
     * greater than height prints landscape. 'hagaki' is Japan Post's postcard, 100 x 148 mm, which
     * fits A6 (105 x 148 mm) badge card holders (owner, 2026-12-15); 'postcard' is the 100 x 150 mm
     * size the owner first named (2026-12-14); 'businesscard' is the Japanese meishi size, 91 x 55 mm.
     */
    public const PAGE_SIZES = [
        'hagaki'       => [100, 148, 6],
        'postcard'     => [100, 150, 6],
        'a6'           => [105, 148, 6],
        'a4'           => [210, 297, 15],
        'businesscard' => [91, 55, 4],
    ];

    /** @var array<string, string> Page size of a template type that has no saved template yet. */
    public const DEFAULT_PAGE_SIZES = [
        'badge'       => 'hagaki',
        'ticket'      => 'a4',
        'receipt'     => 'a4',
        'certificate' => 'a4',
    ];

    /**
     * @var int[] Bleeds a template can have, in mm (2026-12-15: owner, "if we're going to send this
     * off to the printer, we're going to need, say, a 5 mil bleed"). 0 is none: the page is the trim
     * size, as before bleeds existed.
     */
    public const BLEEDS = [0, 3, 5];

    /**
     * @var int Room outside the bleed for the crop marks, in mm, on every side of a template with a
     * bleed: the print-shop page is the trim size plus (bleed + this) on every side.
     */
    public const CROP_MARK_SPACE = 5;

    /** @var string[] Orders the one-PDF download can print its pages in. */
    public const SORT_ORDERS = ['lastname', 'firstname'];

    /**
     * @var string[] What the one-PDF download can print (2026-12-14): the whole page ('full', the
     * default), the static art alone once ('blank', stock for a print shop), or each holder's own
     * content alone ('details', overprinted on that stock). See build_layer().
     */
    public const PRINT_LAYERS = ['full', 'blank', 'details'];

    /**
     * The built-in fallback content for a template type, used until an organiser
     * configures their own via templates.php. Deliberately simple: real visual
     * design is exactly what the TinyMCE editor lets an organiser customise.
     *
     * Built via placeholder::wrap() rather than a fixed string constant, so the
     * fallback content always uses whichever delimiter pair is CURRENTLY
     * configured (mod_confcheckin/delimiterstart/delimiterend) -- otherwise a site
     * that changed the delimiter after this plugin's initial install would get a
     * fallback template full of placeholders in the OLD delimiter, which
     * render()'s regex (built from the current delimiter) would then never match.
     *
     * @param string $templatetype One of self::VALID_TYPES
     * @return string
     */
    public static function default_template(string $templatetype): string {
        $p = static fn (string $name): string => placeholder::wrap($name);

        // Every human-readable fragment comes from a lang string (FABLE.md review,
        // 2026-07-09: they were hard-coded English, so a Japanese site that never
        // customised its templates handed out English certificates -- and
        // templates.php pre-fills the editor with this content too). Rendered in
        // whatever language is current when the fallback is used/pre-filled, same
        // as any other get_string() output.
        $templates = [
            'badge' => '<div style="text-align:center;">'
                . '<h2>' . $p('fullname') . '</h2>'
                . '<p>' . $p('tickettype') . '</p>'
                . '<p>' . $p('confcheckinname') . '</p>'
                . '<div>' . $p('qrcode') . '</div>'
                . '</div>',
            'ticket' => '<h2>' . $p('confcheckinname') . '</h2>'
                . '<p><strong>' . $p('fullname') . '</strong> &mdash; ' . $p('tickettype') . '</p>'
                . '<div>' . $p('qrcode') . '</div>',
            'receipt' => '<h2>' . $p('confcheckinname') . '</h2>'
                . '<p>' . get_string('defaulttemplate:receiptfor', 'confcheckin', $p('fullname')) . '</p>'
                . '<p>' . get_string('defaulttemplate:tickettype', 'confcheckin', $p('tickettype')) . '</p>'
                . '<p>' . get_string('defaulttemplate:cost', 'confcheckin', $p('cost')) . '</p>'
                . '<p>' . get_string('defaulttemplate:origin', 'confcheckin', $p('origin')) . '</p>',
            'certificate' => '<div style="text-align:center;">'
                . '<h1>' . get_string('defaulttemplate:certificatetitle', 'confcheckin') . '</h1>'
                . '<p>' . get_string('defaulttemplate:certifiesthat', 'confcheckin') . '</p>'
                . '<h2>' . $p('fullname') . '</h2>'
                . '<p>' . get_string('defaulttemplate:attended', 'confcheckin', $p('confcheckinname')) . '</p>'
                . '</div>',
        ];

        return $templates[$templatetype] ?? '';
    }

    /**
     * The content to render for a template type: the organiser's own configured
     * confcheckin_template row if one exists and is non-blank, else the built-in
     * fallback -- so an instance that has not yet visited templates.php for a given
     * type still produces a usable PDF rather than a blank/broken one.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param string $templatetype One of self::VALID_TYPES
     * @return string
     */
    public static function get_template_content(int $confcheckinid, string $templatetype): string {
        global $DB;

        $template = $DB->get_record('confcheckin_template', [
            'confcheckin'  => $confcheckinid,
            'templatetype' => $templatetype,
        ]);

        // Decode entities and strip U+00A0 before checking blankness: TinyMCE
        // routinely leaves a lone '&nbsp;' inside an otherwise-empty paragraph to stop
        // the editor collapsing it. strip_tags() does not decode entities, and trim()
        // does not strip a
        // (decoded) non-breaking space either -- trim(strip_tags('<p>&nbsp;</p>')) is
        // the non-empty literal string '&nbsp;', not '', so a template an organiser
        // never actually filled in would have been treated as "configured" and
        // rendered verbatim instead of falling back to the built-in default (caught by
        // test_get_template_content_blank_row_falls_back_to_default()).
        $decoded = html_entity_decode(strip_tags((string) ($template->content ?? '')), ENT_QUOTES, 'UTF-8');
        $stripped = trim(str_replace("\xc2\xa0", ' ', $decoded));
        if ($template && $stripped !== '') {
            return $template->content;
        }

        return self::default_template($templatetype);
    }

    /**
     * The page a template type prints on in one activity: the saved template's page size
     * and margin, or, until one is saved, the type's default (DEFAULT_PAGE_SIZES) with that
     * size's default margin. A saved template with no page size (none should be left after
     * the 2026121400 upgrade) prints on A4, as every template did before page sizes. 'bleed' is the
     * saved template's bleed (BLEEDS), 0 until one is saved.
     *
     * @param int $confcheckinid The confcheckin instance id
     * @param string $templatetype One of self::VALID_TYPES
     * @return array{pagesize: string, width: int, height: int, margin: int, bleed: int}
     */
    public static function get_page_setup(int $confcheckinid, string $templatetype): array {
        global $DB;

        $template = $DB->get_record(
            'confcheckin_template',
            ['confcheckin' => $confcheckinid, 'templatetype' => $templatetype],
            'id, pagesize, pagemargin, bleed'
        );
        if ($template) {
            $pagesize = (string) ($template->pagesize ?? '') !== '' ? (string) $template->pagesize : 'a4';
        } else {
            $pagesize = self::DEFAULT_PAGE_SIZES[$templatetype] ?? 'a4';
        }
        if (!isset(self::PAGE_SIZES[$pagesize])) {
            $pagesize = 'a4';
        }
        [$width, $height, $defaultmargin] = self::PAGE_SIZES[$pagesize];
        $margin = ($template && $template->pagemargin !== null)
            ? self::clamp_margin($pagesize, (int) $template->pagemargin)
            : $defaultmargin;

        $bleed = $template ? (int) $template->bleed : 0;
        if (!in_array($bleed, self::BLEEDS, true)) {
            $bleed = 0;
        }

        return ['pagesize' => $pagesize, 'width' => $width, 'height' => $height, 'margin' => $margin, 'bleed' => $bleed];
    }

    /**
     * The largest margin a page size allows, in mm: under a third of its shorter side, so
     * some of the page is always left to print on.
     *
     * @param string $pagesize A key of self::PAGE_SIZES
     * @return int
     */
    public static function max_margin(string $pagesize): int {
        [$width, $height] = self::PAGE_SIZES[$pagesize] ?? self::PAGE_SIZES['a4'];
        return intdiv(min($width, $height), 3);
    }

    /**
     * A margin brought into 0..max_margin($pagesize).
     *
     * @param string $pagesize A key of self::PAGE_SIZES
     * @param int $margin Margin in mm
     * @return int
     */
    public static function clamp_margin(string $pagesize, int $margin): int {
        return max(0, min($margin, self::max_margin($pagesize)));
    }

    /**
     * Builds a rendered PDF for one ticket, ready for the caller to Output() however
     * it needs (direct download, ZIP bundling, or inline display).
     *
     * @param \stdClass $confcheckin The confcheckin instance record
     * @param \stdClass $tickettype The confcheckin_tickettype record (must belong to $confcheckin)
     * @param \stdClass $ticket The confcheckin_ticket record (must belong to $confcheckin)
     * @param \stdClass $user The ticket holder's user record
     * @param string $templatetype One of self::VALID_TYPES
     * @return \pdf
     * @throws \coding_exception if $templatetype is not one of self::VALID_TYPES
     */
    public static function build(
        \stdClass $confcheckin,
        \stdClass $tickettype,
        \stdClass $ticket,
        \stdClass $user,
        string $templatetype
    ): \pdf {
        $pdf = self::new_document($confcheckin, $templatetype);
        self::add_ticket_page($pdf, $confcheckin, $tickettype, $ticket, $user, $templatetype);

        return $pdf;
    }

    /**
     * Builds one PDF holding every ticket's page, in order (the "all badges in one PDF"
     * download, 2026-12-14). A ticket whose type or holder no longer exists is skipped,
     * as in the ZIP download. The caller has already checked the capability and filtered
     * the tickets to the holders the viewer may reach (ticket_service::get_download_tickets()).
     * For a template with a bleed this is the print shop's PDF: every page the trim size plus the
     * bleed, with crop marks (2026-12-15). A single ticket's PDF (build()) is the trim size.
     *
     * @param \stdClass $confcheckin The confcheckin instance record
     * @param \stdClass[] $tickets Tickets of $confcheckin, in print order
     * @param string $templatetype One of self::VALID_TYPES
     * @return \pdf|null Null when no ticket could be printed
     */
    public static function build_combined(\stdClass $confcheckin, array $tickets, string $templatetype): ?\pdf {
        global $DB;

        $pdf = self::new_document($confcheckin, $templatetype);
        $tickettypes = $DB->get_records('confcheckin_tickettype', ['confcheckin' => $confcheckin->id]);
        $added = 0;
        foreach ($tickets as $ticket) {
            $tickettype = $tickettypes[$ticket->tickettypeid] ?? null;
            $holder = $tickettype ? \core_user::get_user((int) $ticket->userid) : null;
            if (!$tickettype || !$holder || $holder->deleted || (int) $ticket->confcheckin !== (int) $confcheckin->id) {
                continue;
            }
            self::add_ticket_page($pdf, $confcheckin, $tickettype, $ticket, $holder, $templatetype);
            $added++;
        }
        $pdf->set_shop_boxes(true);

        return $added ? $pdf : null;
    }

    /**
     * A new, empty PDF for a template type: its page size and margins, metadata, and the
     * bundled Japanese font in regular and bold.
     *
     * @param \stdClass $confcheckin The confcheckin instance record
     * @param string $templatetype One of self::VALID_TYPES
     * @param array|null $setup A page setup as get_page_setup() returns, for a template that is not
     *     saved (a preview); null for the saved one
     * @return \pdf
     * @throws \coding_exception if $templatetype is not one of self::VALID_TYPES
     */
    public static function new_document(\stdClass $confcheckin, string $templatetype, ?array $setup = null): \pdf {
        global $CFG;

        if (!in_array($templatetype, self::VALID_TYPES, true)) {
            throw new \coding_exception('Unknown confcheckin template type: ' . $templatetype);
        }

        require_once($CFG->libdir . '/pdflib.php');

        $setup ??= self::get_page_setup((int) $confcheckin->id, $templatetype);
        $orientation = $setup['width'] > $setup['height'] ? 'L' : 'P';
        // With a bleed, every page is laid out once on the print shop's sheet: the trim size plus
        // the bleed and room for crop marks on every side. The template covers the trim plus the
        // bleed (its margin counts from the bleed's edge), so art can run past the trim. Which part
        // of that sheet a PDF shows is chosen when it is written (pdf_document::set_shop_boxes()):
        // all of it with crop marks, or the trim alone. With no bleed nothing here changes.
        $outside = $setup['bleed'] > 0 ? $setup['bleed'] + self::CROP_MARK_SPACE : 0;
        $offset = $setup['bleed'] > 0 ? self::CROP_MARK_SPACE : 0;

        // Use pdf_document, not \pdf: it stops TCPDF reading any URL or server file the
        // template HTML names (see its class docblock).
        $pdf = new pdf_document($orientation, 'mm', [$setup['width'] + 2 * $outside, $setup['height'] + 2 * $outside]);
        if ($setup['bleed'] > 0) {
            $pdf->set_trim($setup['width'], $setup['height'], $setup['bleed'], self::CROP_MARK_SPACE);
        }
        $pdf->SetPrintHeader(false);
        $pdf->SetPrintFooter(false);
        $pdf->SetCreator('Moodle mod_confcheckin');
        $pdf->SetTitle(format_string($confcheckin->name) . ' - ' . get_string($templatetype, 'confcheckin'));
        $pdf->SetMargins($setup['margin'] + $offset, $setup['margin'] + $offset, $setup['margin'] + $offset);
        $pdf->SetAutoPageBreak(true, $setup['margin'] + $offset);

        // Without this, TCPDF falls back to its own default (Latin-only Helvetica),
        // which has no CJK glyph coverage -- every template with Japanese content
        // (or any other non-Latin script Noto Sans JP covers) rendered as mojibake.
        // Moodle core's own CJK CID font support is deliberately unusable here (see
        // lib/pdflib.php's get_font_families(), which filters out 'cid0*' fonts), so
        // this plugin bundles its own font instead, under thirdparty/ (same
        // convention as amd/src/scanner.js's vendored jsQR) -- see
        // thirdparty/notosansjp/README.md and thirdpartylibs.xml.
        //
        // Regular and Bold weights are bundled (Bold since 2026-12-14), so <strong>, <b>
        // and headings print truly bold. There is no italic weight: I and BI reuse the
        // upright files, because TCPDF throws when a requested style has no font file.
        $fontdir = $CFG->dirroot . '/mod/confcheckin/thirdparty/notosansjp/';
        $pdf->AddFont('notosansjp', '', $fontdir . 'notosansjp.php');
        $pdf->AddFont('notosansjp', 'B', $fontdir . 'notosansjpb.php');
        $pdf->AddFont('notosansjp', 'I', $fontdir . 'notosansjp.php');
        $pdf->AddFont('notosansjp', 'BI', $fontdir . 'notosansjpb.php');
        $pdf->SetFont('notosansjp', '');

        return $pdf;
    }

    /**
     * Adds one ticket's rendered template as a new page of $pdf.
     *
     * @param \pdf $pdf A document from new_document() for the same instance and type
     * @param \stdClass $confcheckin The confcheckin instance record
     * @param \stdClass $tickettype The confcheckin_tickettype record (must belong to $confcheckin)
     * @param \stdClass $ticket The confcheckin_ticket record (must belong to $confcheckin)
     * @param \stdClass $user The ticket holder's user record
     * @param string $templatetype One of self::VALID_TYPES
     * @return void
     */
    public static function add_ticket_page(
        \pdf $pdf,
        \stdClass $confcheckin,
        \stdClass $tickettype,
        \stdClass $ticket,
        \stdClass $user,
        string $templatetype
    ): void {
        $content = self::get_template_content((int) $confcheckin->id, $templatetype);
        $context = placeholder::build_context($confcheckin, $tickettype, $ticket, $user, $templatetype);
        self::write_page($pdf, $content, $context, false);
    }

    /**
     * Builds the PDF of a template that need not be saved, for a real ticket or a made-up holder.
     *
     * @param \stdClass $confcheckin The confcheckin instance record
     * @param string $templatetype One of self::VALID_TYPES
     * @param array $template template_service::FIELDS, with page settings already checked
     * @param array $context From placeholder::build_context() or placeholder::sample_context()
     * @return \pdf At the trim size, like one ticket's PDF
     */
    public static function build_preview(
        \stdClass $confcheckin,
        string $templatetype,
        array $template,
        array $context
    ): \pdf {
        [$width, $height] = self::PAGE_SIZES[$template['pagesize']];
        $pdf = self::new_document($confcheckin, $templatetype, [
            'pagesize' => $template['pagesize'],
            'width'    => $width,
            'height'   => $height,
            'margin'   => (int) $template['pagemargin'],
            'bleed'    => (int) $template['bleed'],
        ]);
        self::write_page($pdf, $template['content'], $context, false);

        return $pdf;
    }

    /**
     * How many images of a template inline_images() would leave out whatever they hold: not an
     * embedded PNG, JPEG or GIF, and not on a host images may come from. Nothing is fetched.
     *
     * @param string $html Template HTML
     * @return int
     */
    public static function count_dropped_images(string $html): int {
        $dropped = 0;
        preg_match_all('/<img\b[^>]*>/i', $html, $tags);
        foreach ($tags[0] as $tag) {
            if (!preg_match('/\bsrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $match)) {
                continue;
            }
            $src = trim(html_entity_decode(($match[1] ?? '') . ($match[2] ?? '') . ($match[3] ?? ''), ENT_QUOTES | ENT_HTML5));
            $embedded = preg_match('~^data:image/(png|jpe?g|gif);base64,~i', $src);
            if (!$embedded && !(preg_match('~^https?://~i', $src) && self::is_allowed_image_host($src))) {
                $dropped++;
            }
        }
        return $dropped;
    }

    /**
     * Renders template content with a context onto a new page of $pdf.
     *
     * @param \pdf $pdf A document from new_document()
     * @param string $content Template content
     * @param array $context From placeholder::build_context()
     * @param bool $marklayers Whether to mark the holder's content for the print layers
     * @return void
     */
    private static function write_page(\pdf $pdf, string $content, array $context, bool $marklayers): void {
        $html = self::inline_images(placeholder::render($content, $context, $marklayers));

        $pdf->AddPage();
        if ($marklayers) {
            $pdf->mark_layers_start();
        }
        $pdf->writeHTML($html, true, false, true, false, '');
    }

    /**
     * One print layer of the one-PDF download (2026-12-14, MoodleMoot Japan 2027): 'blank' is a
     * single page of the template's static art, with no holder's content at all, for a print shop
     * to print in bulk; 'details' is a page per ticket with only that holder's own content (every
     * placeholder but SHARED_PLACEHOLDERS, ticket markers, the QR code, [[ifpresenter]] blocks)
     * and no static art, to overprint on that stock. Printed one on the other they give the full
     * badge.
     *
     * Every holder's page is laid out once, with the holder's content marked (placeholder::
     * render()); both layers are cut from that one layout, so they cannot drift apart. The static
     * art must be in the same place on every badge, which it is not when the holder's content moves
     * it: a talk list or long name that pushes the sponsors down, a name on the same centred line
     * as static text. So every holder's static art (pdf_document::static_fingerprint()) is
     * compared with the layout most badges share; a badge that differs, or runs onto a second
     * page, refuses both layers, naming its holder. The blank is cut from a badge with that layout,
     * with the holder's content hidden and replaced by stand-ins (stand_in_context()).
     * Tickets are filtered as in build_combined().
     *
     * @param \stdClass $confcheckin The confcheckin instance record
     * @param \stdClass[] $tickets Tickets of $confcheckin, in print order
     * @param string $templatetype One of self::VALID_TYPES
     * @param string $layer 'blank' or 'details'
     * @return \pdf|null Null when no ticket could be printed
     * @throws \coding_exception for a layer other than 'blank' or 'details'
     * @throws \moodle_exception error:layersmove when a holder's content moves the static art,
     *         error:layersplit when the template cannot be split into layers
     */
    public static function build_layer(
        \stdClass $confcheckin,
        array $tickets,
        string $templatetype,
        string $layer
    ): ?\pdf {
        global $DB;

        if ($layer !== 'blank' && $layer !== 'details') {
            throw new \coding_exception('Unknown print layer: ' . $layer);
        }
        $content = self::get_template_content((int) $confcheckin->id, $templatetype);
        $tickettypes = $DB->get_records('confcheckin_tickettype', ['confcheckin' => $confcheckin->id]);
        $pdf = self::new_document($confcheckin, $templatetype);
        $holders = [];
        $contexts = [];
        $moved = [];
        foreach ($tickets as $ticket) {
            $tickettype = $tickettypes[$ticket->tickettypeid] ?? null;
            $holder = $tickettype ? \core_user::get_user((int) $ticket->userid) : null;
            if (!$tickettype || !$holder || $holder->deleted || (int) $ticket->confcheckin !== (int) $confcheckin->id) {
                continue;
            }
            $context = placeholder::build_context($confcheckin, $tickettype, $ticket, $holder, $templatetype);
            $pages = $pdf->getNumPages();
            self::write_page($pdf, $content, $context, true);
            if ($pdf->getNumPages() !== $pages + 1) {
                // The holder's content ran onto another page: it pushed the static art too.
                $moved[] = fullname($holder);
                continue;
            }
            $holders[$pages + 1] = fullname($holder);
            $contexts[$pages + 1] = $context;
        }
        if (!$holders && !$moved) {
            return null;
        }

        // The static art of every badge must be where it is on most of them. The blank stock is
        // cut from one of those badges, with the holder's content hidden: laid out from empty
        // values instead, an empty name line would collapse and move everything below it.
        $fingerprints = array_map(fn (int $page): string => $pdf->static_fingerprint($page), array_keys($holders));
        $counts = array_count_values($fingerprints);
        $reference = $fingerprints ? array_search(max($counts), $counts, true) : null;
        $blankpage = null;
        foreach (array_keys($holders) as $i => $page) {
            if ($fingerprints[$i] !== $reference) {
                $moved[] = $holders[$page];
            } else if ($blankpage === null) {
                $blankpage = $page;
            }
        }
        if ($moved) {
            $shown = array_slice($moved, 0, 10);
            // Escaped: the message is shown through redirect(), which prints it as HTML.
            $a = (object) [
                'names' => implode(', ', array_map('s', $shown)),
                'count' => count($moved),
                'more'  => count($moved) - count($shown),
            ];
            throw new \moodle_exception($a->more ? 'error:layersmovemore' : 'error:layersmove', 'confcheckin', '', $a);
        }

        if ($layer === 'blank') {
            $blank = self::new_document($confcheckin, $templatetype);
            self::write_page($blank, $content, self::stand_in_context($contexts[$blankpage]), true);
            if ($blank->static_fingerprint(1) !== $reference) {
                // A stand-in changed the layout: an image whose printed size is not fixed by its tag.
                throw new \moodle_exception('error:layersplit', 'confcheckin');
            }
            $blank->set_print_layer('blank');
            $blank->set_shop_boxes(true);
            return $blank;
        }
        foreach (array_keys($holders) as $page) {
            // Splits now, so a template that cannot be split is refused before any download starts.
            $pdf->layer_content($page, 'details');
        }
        $pdf->set_print_layer('details');

        return $pdf;
    }

    /**
     * A holder's context for laying out the blank stock (2026-12-14): the same layout, nothing of
     * the holder's in the file. The layer filter takes the holder's content out of the page, but
     * TCPDF writes every image it was given into the file and every link as an annotation, drawn
     * or not: the blank would carry one holder's QR code (a valid ticket) and talk links. So each
     * inline image becomes a blank PNG of the same pixel size, which prints at the same size, and
     * each link becomes a span. The glyphs of the holder's text stay in the embedded font subset,
     * as shapes, not as text.
     *
     * @param array $context From placeholder::build_context()
     * @return array
     */
    private static function stand_in_context(array $context): array {
        $standins = [];
        $image = static function (array $matches) use (&$standins): string {
            $size = @getimagesizefromstring((string) base64_decode(preg_replace('/\s+/', '', $matches[2]), true));
            [$width, $height] = $size ? [max(1, (int) $size[0]), max(1, (int) $size[1])] : [1, 1];
            $key = $width . 'x' . $height;
            if (!isset($standins[$key])) {
                $gd = imagecreate($width, $height);
                imagecolorallocate($gd, 255, 255, 255);
                ob_start();
                imagepng($gd, null, 9);
                $standins[$key] = 'data:image/png;base64,' . base64_encode((string) ob_get_clean());
                imagedestroy($gd);
            }
            return $matches[1] . $standins[$key];
        };
        foreach ($context as $name => $value) {
            if (is_string($value) && $value !== '') {
                $pattern = '~(\bsrc\s*=\s*["\']?)data:image/[a-z]+;base64,([A-Za-z0-9+/=\s]*)~i';
                $value = preg_replace_callback($pattern, $image, $value);
                $context[$name] = preg_replace(['~<a\b[^>]*>~i', '~</a\s*>~i'], ['<span>', '</span>'], $value);
            }
        }

        return $context;
    }

    /**
     * Rewrites every <img> in rendered template HTML so TCPDF only ever sees inline
     * image data: a data:image/(png|jpeg|gif);base64 source (the [[qrcode]] image,
     * or one an organiser pasted) is kept; an http(s) source on an allowed host (this
     * site, or one listed in the imagehosts setting: is_allowed_image_host()) is fetched
     * through Moodle's \curl, which applies curlsecurityblockedhosts/curlsecurityallowedport,
     * and inlined if what comes back is a PNG, JPEG or GIF; every other <img> (local
     * paths, file://, SVG data, TCPDF's '@' streams, a blocked or failed fetch) is
     * dropped. Left to itself TCPDF fetches template image URLs with its own raw
     * curl and reads absolute paths off the server's disk. pdf_document refuses those
     * reads anyway; this keeps legitimate remote logos working and drops what it would
     * refuse, rather than letting an SVG/EPS source make TCPDF throw.
     *
     * @param string $html Rendered template HTML
     * @return string The same HTML with only inline images left
     */
    public static function inline_images(string $html): string {
        $srcpattern = '/\bsrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i';

        return preg_replace_callback('/<img\b[^>]*>/i', static function (array $matches) use ($srcpattern): string {
            $tag = $matches[0];
            if (preg_match_all($srcpattern, $tag, $srcs, PREG_SET_ORDER) !== 1) {
                // No src is harmless; two is ambiguous (TCPDF keeps the last), so drop it.
                return $srcs ? '' : $tag;
            }
            // Groups 1-3 are the double-quoted, single-quoted and bare forms; only one matched.
            $raw = ($srcs[0][1] ?? '') . ($srcs[0][2] ?? '') . ($srcs[0][3] ?? '');
            $src = trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

            if (preg_match('~^data:image/(png|jpe?g|gif);base64,[A-Za-z0-9+/=\s]*$~i', $src)) {
                return $tag;
            }
            if (!preg_match('~^https?://~i', $src) || !self::is_allowed_image_host($src)) {
                return '';
            }
            $datauri = self::fetch_remote_image($src);
            if ($datauri === null) {
                return '';
            }

            return str_replace($srcs[0][0], 'src="' . $datauri . '"', $tag);
        }, $html);
    }

    /**
     * Whether a template image URL is on a host the server may fetch from: this site's
     * own, or one an administrator listed in the mod_confcheckin | imagehosts setting
     * (one host per line, exact names, case ignored). Without this a template author
     * could make the server request any address it can reach (preflight 7g, 2026-12-05).
     *
     * @param string $url An http(s) URL
     * @return bool
     */
    private static function is_allowed_image_host(string $url): bool {
        global $CFG;

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === '') {
            return false;
        }
        $allowed = [strtolower((string) parse_url($CFG->wwwroot, PHP_URL_HOST))];
        foreach (preg_split('/[\s,]+/', (string) get_config('mod_confcheckin', 'imagehosts')) as $listed) {
            if (trim($listed) !== '') {
                $allowed[] = strtolower(trim($listed));
            }
        }
        return in_array($host, $allowed, true);
    }

    /**
     * Fetches a remote template image through Moodle's \curl (so the site's curl
     * security settings apply) and returns it as a data: URI, or
     * null if it is blocked, fails, is too large or is not a PNG, JPEG or GIF. Cached
     * per request: the bulk badge ZIP (badges.php) renders the same template once per
     * ticket. A redirect is followed only to a host is_allowed_image_host() accepts too.
     *
     * @param string $url An http(s) URL
     * @return string|null
     */
    private static function fetch_remote_image(string $url): ?string {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');

        $cache = \cache::make_from_params(\cache_store::MODE_REQUEST, 'mod_confcheckin', 'inlineimages');
        $cached = $cache->get($url);
        if ($cached !== false) {
            return $cached === '' ? null : $cached;
        }

        $datauri = '';
        $target = $url;
        for ($redirects = 0; $redirects <= 3; $redirects++) {
            $curl = new \curl();
            $content = $curl->get($target, [], [
                'CURLOPT_TIMEOUT'        => 10,
                'CURLOPT_CONNECTTIMEOUT' => 5,
                'CURLOPT_MAXFILESIZE'    => self::MAX_REMOTE_IMAGE_BYTES,
                'CURLOPT_FOLLOWLOCATION' => 0,
            ]);
            $info = $curl->get_info();
            $httpcode = (int) ($info['http_code'] ?? 0);
            $target = (string) ($info['redirect_url'] ?? '');
            if (!preg_match('~^https?://~i', $target) || !self::is_allowed_image_host($target)) {
                break;
            }
        }
        if (
            !$curl->get_errno() && $httpcode === 200 && is_string($content)
            && $content !== '' && strlen($content) <= self::MAX_REMOTE_IMAGE_BYTES
        ) {
            $info = @getimagesizefromstring($content);
            if ($info && in_array($info['mime'] ?? '', self::INLINE_IMAGE_TYPES, true)) {
                $datauri = 'data:' . $info['mime'] . ';base64,' . base64_encode($content);
            }
        }
        $cache->set($url, $datauri);

        return $datauri === '' ? null : $datauri;
    }

    /**
     * A safe, descriptive filename for a rendered PDF, e.g. "my-conf-badge-42.pdf".
     *
     * @param \stdClass $confcheckin The confcheckin instance record
     * @param string $templatetype One of self::VALID_TYPES
     * @param \stdClass $ticket The confcheckin_ticket record (only its id is used)
     * @return string
     */
    public static function filename(\stdClass $confcheckin, string $templatetype, \stdClass $ticket): string {
        return clean_filename(format_string($confcheckin->name) . '-' . $templatetype . '-' . $ticket->id . '.pdf');
    }

    /**
     * A safe filename for the one-PDF download of every ticket, e.g. "my-conf-badges.pdf", or of
     * one print layer, e.g. "my-conf-badges-blank.pdf".
     *
     * @param \stdClass $confcheckin The confcheckin instance record
     * @param string $templatetype One of self::VALID_TYPES
     * @param string $layer One of self::PRINT_LAYERS
     * @return string
     */
    public static function combined_filename(\stdClass $confcheckin, string $templatetype, string $layer = 'full'): string {
        $suffix = $layer === 'full' ? '' : '-' . $layer;
        return clean_filename(format_string($confcheckin->name) . '-' . $templatetype . 's' . $suffix . '.pdf');
    }
}
