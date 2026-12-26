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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/pdflib.php');

/**
 * Moodle's \pdf with TCPDF's own file access shut off, for rendering
 * organiser-authored template HTML.
 *
 * TCPDF's writeHTML() fetches whatever an <img src>, <link href> (stylesheet),
 * list-style "img|" bullet or SVG <image href> names: http(s) URLs through its own
 * raw file_get_contents()/curl (lib/tcpdf/include/tcpdf_static.php fileGetContents()
 * and url_exists()), which ignores Moodle's curlsecurityblockedhosts/allowedports,
 * and absolute local paths straight off the server's disk. Every one of those reads
 * goes through the two protected helpers overridden here (fileExists() gates
 * Image() before its getimagesize(); getCachedFileContents() is what Image(),
 * ImageSVG(), ImageEps() and the stylesheet loader read through), so refusing
 * everything except this document's own temp files closes them all at the sink,
 * whatever the HTML looked like. Images an organiser wants in a template reach
 * TCPDF as data: URIs instead -- pdf_generator::inline_images() turns remote ones
 * into those through Moodle's own \curl before writeHTML() is called.
 *
 * Print layers (2026-12-14): a page written with placeholder::render()'s layer marks can be
 * split into its static art (the "blank" layer, for pre-printed stock) and the holder's own
 * content (the "details" layer, overprinted on that stock). Each mark becomes one comment line
 * in the page's content stream, at the point TCPDF reached while laying the page out, so both
 * layers come from the one layout and line up exactly. See layer_content().
 *
 * @package    mod_confcheckin
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pdf_document extends \pdf {
    /**
     * Whether $file is one of the temp files TCPDF itself wrote for this document
     * (TCPDF_STATIC::getObjFilename(): K_PATH_CACHE . '__tcpdf_<file_id>_...'), e.g.
     * a decoded data: image or the alpha/plain halves of a transparent PNG. Scoped to
     * this document's own random file_id, so a template cannot name another request's
     * temp image (such as someone else's QR code) either.
     *
     * @param mixed $file The path TCPDF wants to read
     * @return bool
     */
    protected function is_own_temp_file($file): bool {
        if (!is_string($file) || $file === '' || strpos($file, '://') !== false) {
            return false;
        }
        if (strpos(basename($file), '__tcpdf_' . $this->file_id . '_') !== 0) {
            return false;
        }
        $dir = realpath(dirname($file));
        $cachedir = realpath(K_PATH_CACHE);

        return $dir !== false && $cachedir !== false && $dir === $cachedir;
    }

    /**
     * Refuses every file but this document's own temp files (see the class docblock).
     *
     * @param string $file The path or URL TCPDF wants to test
     * @return bool
     */
    protected function fileExists($file) { // phpcs:ignore moodle.NamingConventions.ValidFunctionName -- TCPDF's name.
        if (!$this->is_own_temp_file($file)) {
            return false;
        }

        return parent::fileExists($file);
    }

    /**
     * Refuses to read anything but this document's own temp files (see the class docblock).
     *
     * @param string $file The path or URL TCPDF wants to read
     * @return string|false
     */
    protected function getCachedFileContents($file) { // phpcs:ignore moodle.NamingConventions.ValidFunctionName -- TCPDF's name.
        if (!$this->is_own_temp_file($file)) {
            return false;
        }

        return parent::getCachedFileContents($file);
    }

    /** @var string Start of the content-stream comment that marks a layer boundary (no digits: TCPDF shifts numbers). */
    private const LAYER_MARK = '%confcheckin-layer-';

    /** @var string|null The layer _putpages() prints: null (everything), 'blank' or 'details'. */
    private $printlayer = null;

    /**
     * @var float[]|null With a bleed (2026-12-15): the trim width and height, the bleed and the crop
     * mark space, in mm (pdf_generator::new_document()). Null: the page is the trim, as before bleeds.
     */
    private $trim = null;

    /** @var bool With a bleed: write the print shop's page (bleed, crop marks) rather than the trim. */
    private $shopboxes = false;

    /**
     * Says that every page is laid out on a print shop's sheet: the trim size plus the bleed and the
     * crop mark space on every side. The PDF shows the trim alone unless set_shop_boxes() is set.
     *
     * @param float $width Trim width, mm
     * @param float $height Trim height, mm
     * @param float $bleed Bleed on every side, mm
     * @param float $markspace Room for crop marks outside the bleed, mm
     * @return void
     */
    public function set_trim(float $width, float $height, float $bleed, float $markspace): void {
        $this->trim = [$width, $height, $bleed, $markspace];
    }

    /**
     * Chooses what a PDF with a bleed shows: the whole sheet, with its BleedBox and TrimBox and crop
     * marks in the space outside the bleed, for a print shop (true); or the trim alone, every page box
     * set to it, for an office printer or cards already cut (false, the default). The layout is the
     * same either way. No effect without set_trim().
     *
     * @param bool $shop
     * @return void
     */
    public function set_shop_boxes(bool $shop): void {
        $this->shopboxes = $shop;
    }

    /**
     * Sets a page's boxes for set_trim(), and with set_shop_boxes() adds the crop marks: at each
     * corner, a line on the line of each trim edge, from the sheet's edge to 0.5 mm short of the
     * bleed, in registration (all inks).
     *
     * @param int $page
     * @return void
     */
    private function apply_trim(int $page): void {
        [$width, $height, $bleed, $markspace] = $this->trim;
        $k = $this->k;
        $sheetw = ($width + 2 * ($bleed + $markspace)) * $k;
        $sheeth = ($height + 2 * ($bleed + $markspace)) * $k;
        $box = fn (float $inset): array => ['llx' => $inset * $k, 'lly' => $inset * $k,
            'urx' => $sheetw - $inset * $k, 'ury' => $sheeth - $inset * $k];
        $trim = $box($bleed + $markspace);
        if (!$this->shopboxes) {
            foreach (['MediaBox', 'CropBox', 'BleedBox', 'TrimBox', 'ArtBox'] as $name) {
                $this->pagedim[$page][$name] = $trim;
            }
            return;
        }
        $sheet = $box(0);
        $this->pagedim[$page]['MediaBox'] = $sheet;
        $this->pagedim[$page]['CropBox'] = $sheet;
        $this->pagedim[$page]['BleedBox'] = $box($markspace);
        $this->pagedim[$page]['TrimBox'] = $trim;
        $this->pagedim[$page]['ArtBox'] = $trim;

        $end = ($markspace - 0.5) * $k;
        $lines = [];
        foreach ([$trim['llx'], $trim['urx']] as $x) {
            $lines[] = [$x, 0, $x, $end];
            $lines[] = [$x, $sheeth - $end, $x, $sheeth];
        }
        foreach ([$trim['lly'], $trim['ury']] as $y) {
            $lines[] = [0, $y, $end, $y];
            $lines[] = [$sheetw - $end, $y, $sheetw, $y];
        }
        $marks = "q 1 1 1 1 K 0.3 w 0 J [] 0 d";
        foreach ($lines as [$x1, $y1, $x2, $y2]) {
            $marks .= sprintf("\n%F %F m %F %F l S", $x1, $y1, $x2, $y2);
        }
        $this->setPageBuffer($page, $this->getPageBuffer($page) . "\n" . $marks . "\nQ");
    }

    /** @var float What the holder's font sizes are multiplied by (set_holder_scale()). */
    protected $holderscale = 1.0;

    /** @var float The size, in points, that text is not made smaller than. */
    protected $holderminimum = 0.0;

    /** @var float The largest size, in points, of the text that is made smaller. */
    protected $holderlargest = INF;

    /** @var bool Whether names are kept on one line (keep_names_on_one_line()). */
    protected $onelinenames = false;

    /** @var int How many of the holder's marked elements are open (protected: TCPDF's rollback restores it). */
    protected $holderdepth = 0;

    /**
     * Sets how large the holder's marked text is printed from now on, so that a long talk list or
     * name can be made to fit. The template's own text and all images keep their size.
     *
     * @param float $scale 1 is the template's sizes
     * @param float $minimum Points: no text is made smaller than this; smaller text stays as it is
     * @param float $largest Points: text larger than this stays as it is
     * @return void
     */
    public function set_holder_scale(float $scale, float $minimum, float $largest = INF): void {
        $this->holderscale = $scale;
        $this->holderminimum = $minimum;
        $this->holderlargest = $largest;
    }

    /**
     * Makes long names smaller so that each stays on one line, as placeholder::ONE_LINE_CLASS does
     * for any element.
     *
     * @return void
     */
    public function keep_names_on_one_line(): void {
        $this->onelinenames = true;
    }

    // phpcs:disable moodle.NamingConventions.ValidFunctionName -- TCPDF's name.
    /**
     * TCPDF's list of the elements of some HTML, with the holder's font sizes scaled. TCPDF lays a
     * table cell out by calling this again with the cell's HTML: inside a table of the holder's all
     * of it is the holder's, and sizes inherited from outside the cell are scaled already.
     *
     * A template element around nothing but the holder's text (<span style="font-size:24pt;">
     * [[lastname]]</span>) is scaled with it: TCPDF would keep the line as high as the larger size.
     *
     * @param string $html
     * @return array
     */
    protected function getHtmlDomArray($html) {
        // phpcs:enable
        $dom = parent::getHtmlDomArray($html);
        $sizes = array_map(static fn (array $element) => $element['fontsize'] ?? null, $dom);
        if ($this->holderscale < 1) {
            $dom = $this->scale_holder_text($dom);
        }

        return $this->fit_lines($dom, $sizes);
    }

    /**
     * Applies set_holder_scale() to TCPDF's DOM array.
     *
     * @param array $dom
     * @return array
     */
    private function scale_holder_text(array $dom): array {
        $nested = $this->holderdepth > 0;
        $holders = [0 => $nested];
        $wrappers = self::holder_only_elements($dom);
        foreach ($dom as $key => $element) {
            if ($key === 0) {
                continue;
            }
            $parent = (int) ($element['parent'] ?? 0);
            if (!empty($element['tag']) && empty($element['opening'])) {
                // A closing tag goes back to what was in force around its element.
                $parent = (int) ($dom[$parent]['parent'] ?? 0);
            }
            $holders[$key] = ($holders[$parent] ?? $nested) || self::is_marked($element) || isset($wrappers[$key]);
            $size = $element['fontsize'] ?? null;
            if ($size === null || !$holders[$key] || ($nested && $size == $dom[0]['fontsize'])) {
                continue;
            }
            if ($size <= $this->holderlargest) {
                $dom[$key]['fontsize'] = max(min($size, $this->holderminimum), $size * $this->holderscale);
            }
        }

        return $dom;
    }

    /** @var float How small keeping text on one line makes it, against the size in the template. */
    private const ONE_LINE_SMALLEST = 0.4;

    /**
     * Makes the text that asks for one line (names, placeholder::ONE_LINE_CLASS) smaller until its
     * line fits the width of the cell, or page, being laid out. Text that would need less than
     * ONE_LINE_SMALLEST of its size, or less than the smallest readable size, gets that size and
     * wraps. Text that fits is not touched.
     *
     * @param array $dom TCPDF's HTML DOM array
     * @param array $sizes The template's font size of each element, by id; null for text
     * @return array
     */
    private function fit_lines(array $dom, array $sizes): array {
        $width = $this->w - $this->rMargin - $this->lMargin - $this->cell_padding['L'] - $this->cell_padding['R'];
        $lines = [[]];
        $askers = [];
        foreach ($dom as $key => $element) {
            if ($key === 0) {
                continue;
            }
            if (!empty($element['tag'])) {
                if (!empty($element['block']) || in_array($element['value'], ['br', 'hr'], true)) {
                    $lines[] = [];
                }
                continue;
            }
            $asker = null;
            for ($at = (int) $element['parent']; $at > 0; $at = (int) $dom[$at]['parent']) {
                if (in_array($dom[$at]['value'], ['td', 'th'], true)) {
                    // TCPDF lays the cell out by itself, in its own width: fitted then.
                    continue 2;
                }
                if ($this->asks_one_line($dom[$at])) {
                    $asker = $at;
                }
            }
            // Only elements have a font; text is written in that of the element around it.
            $font = $dom[(int) $element['parent']];
            $lines[count($lines) - 1][$key] = $this->GetStringWidth(
                $element['value'],
                $font['fontname'],
                $font['fontstyle'],
                $font['fontsize']
            );
            if ($asker !== null) {
                $askers[$key] = $asker;
            }
        }

        $wrappers = $askers ? self::holder_only_elements($dom) : [];
        $factors = [];
        foreach ($lines as $line) {
            $own = array_sum(array_intersect_key($line, $askers));
            $others = array_sum($line) - $own;
            if ($own <= 0 || $own + $others <= $width) {
                continue;
            }
            // A little less than the width: TCPDF wraps a line that fits it exactly.
            $factor = ($width * 0.99 - $others) / $own;
            if ($others > 0 && $factor < self::ONE_LINE_SMALLEST) {
                // Inside a paragraph that wraps anyway: only the text itself has to fit.
                $factor = min(1, $width * 0.99 / $own);
            }
            foreach (array_keys(array_intersect_key($line, $askers)) as $key) {
                // Every element that holds nothing else, up to the one that asks and the template's
                // elements around it: they set how high the line is.
                for ($at = (int) $dom[$key]['parent']; $at > 0; $at = (int) $dom[$at]['parent']) {
                    $around = $at < $askers[$key];
                    $alone = !array_diff_key(self::text_inside($dom, $at), array_intersect_key($line, $askers));
                    if (!$alone || ($around && !isset($wrappers[$at])) || !empty($dom[$at]['block'])) {
                        break;
                    }
                    $factors[$at] = $factor;
                }
            }
        }
        foreach ($factors as $key => $factor) {
            $size = $dom[$key]['fontsize'];
            $smallest = max($this->holderminimum, $sizes[$key] * self::ONE_LINE_SMALLEST);
            $dom[$key]['fontsize'] = min($size, max($smallest, $size * $factor));
        }
        if ($factors) {
            foreach ($dom as $key => $element) {
                if ($key > 0 && !empty($element['tag']) && empty($element['opening'])) {
                    // A closing tag goes back to the size around its element.
                    $dom[$key]['fontsize'] = $dom[(int) $dom[(int) $element['parent']]['parent']]['fontsize'];
                }
            }
        }

        return $dom;
    }

    /**
     * Whether an element asks for its text to stay on one line.
     *
     * @param array $element An element of TCPDF's HTML DOM array
     * @return bool
     */
    private function asks_one_line(array $element): bool {
        $classes = preg_split('/\s+/', (string) ($element['attribute']['class'] ?? ''));
        return in_array(placeholder::ONE_LINE_CLASS, $classes, true)
            || ($this->onelinenames && !empty($element['attribute'][placeholder::ONE_LINE_ATTRIBUTE]));
    }

    /**
     * The runs of text inside an element (or the run itself), blank ones left out.
     *
     * @param array $dom TCPDF's HTML DOM array
     * @param int $element Element id
     * @return bool[] Keyed by element id
     */
    private static function text_inside(array $dom, int $element): array {
        $found = [];
        foreach ($dom as $key => $candidate) {
            if ($key === 0 || !empty($candidate['tag']) || trim((string) $candidate['value']) === '') {
                continue;
            }
            for ($at = $key; $at > 0; $at = (int) $dom[$at]['parent']) {
                if ($at === $element) {
                    $found[$key] = true;
                    break;
                }
            }
        }
        return $found;
    }

    /** @var string[] Elements that hold cells: their size is not the size of one run of text. */
    private const TABLE_TAGS = ['table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th'];

    /**
     * The template's elements that hold text or images of the holder and none of the template's.
     *
     * @param array $dom TCPDF's HTML DOM array
     * @return bool[] Keyed by element id
     */
    private static function holder_only_elements(array $dom): array {
        $holder = [];
        $static = [];
        foreach ($dom as $key => $element) {
            $istag = !empty($element['tag']);
            $draws = $istag ? !empty($element['opening']) && $element['value'] === 'img'
                : trim(str_replace("\u{a0}", ' ', html_entity_decode((string) $element['value']))) !== '';
            if ($key === 0 || !$draws) {
                continue;
            }
            $ancestors = [];
            $marked = false;
            for ($at = $key; $at > 0; $at = (int) $dom[$at]['parent']) {
                $marked = $marked || self::is_marked($dom[$at]);
                $ancestors[$at] = true;
            }
            if ($marked) {
                $holder += $ancestors;
            } else {
                $static += $ancestors;
            }
        }

        return array_filter(
            array_diff_key($holder, $static),
            static fn (int $key): bool => !in_array($dom[$key]['value'], self::TABLE_TAGS, true),
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * Marks the start of the template's own content on the current page. Everything TCPDF wrote
     * before it (the page set-up) stays in both layers; call it after AddPage(), before writeHTML().
     *
     * @return void
     */
    public function mark_layers_start(): void {
        $this->holderdepth = 0;
        $this->_out($this->layer_state() . ' ' . self::LAYER_MARK . 'page');
    }

    // phpcs:disable moodle.NamingConventions.ValidFunctionName -- TCPDF's name.
    /**
     * Writes a layer boundary into the content stream when writeHTML() opens an element
     * placeholder::render() marked as the holder's content, then lets TCPDF handle the tag. A
     * marked self-closing element (an image: TCPDF draws it in this handler) gets the closing
     * boundary straight after.
     *
     * @param array $dom The HTML DOM array
     * @param int $key Current element id
     * @param bool $cell Whether the HTML is written in a cell
     * @return array The DOM array, as TCPDF's own handler returns it
     */
    protected function openHTMLTagHandler($dom, $key, $cell) {
        // phpcs:enable
        if (!self::is_marked($dom[$key])) {
            return parent::openHTMLTagHandler($dom, $key, $cell);
        }
        $this->_out($this->layer_state() . ' ' . self::LAYER_MARK . 'begin');
        $this->holderdepth++;
        $dom = parent::openHTMLTagHandler($dom, $key, $cell);
        if (!empty($dom[$key]['self'])) {
            $this->holderdepth--;
            $this->_out($this->layer_state() . ' ' . self::LAYER_MARK . 'end');
        }

        return $dom;
    }

    // phpcs:disable moodle.NamingConventions.ValidFunctionName -- TCPDF's name.
    /**
     * Writes the closing layer boundary when writeHTML() closes a marked element.
     *
     * @param array $dom The HTML DOM array
     * @param int $key Current element id
     * @param bool $cell Whether the HTML is written in a cell
     * @param float $maxbottomliney Maximum y value of the current line
     * @return array The DOM array, as TCPDF's own handler returns it
     */
    protected function closeHTMLTagHandler($dom, $key, $cell, $maxbottomliney = 0) {
        // phpcs:enable
        $dom = parent::closeHTMLTagHandler($dom, $key, $cell, $maxbottomliney);
        $opening = $dom[$dom[$key]['parent'] ?? -1] ?? null;
        if ($opening && empty($opening['self']) && self::is_marked($opening)) {
            $this->holderdepth = max(0, $this->holderdepth - 1);
            $this->_out($this->layer_state() . ' ' . self::LAYER_MARK . 'end');
        }

        return $dom;
    }

    /**
     * Whether a DOM element is an opening tag placeholder::render() marked as the holder's content.
     *
     * @param array $element An element of TCPDF's HTML DOM array
     * @return bool
     */
    private static function is_marked(array $element): bool {
        return !empty($element['tag']) && !empty($element['opening'])
            && ($element['attribute'][placeholder::LAYER_ATTRIBUTE] ?? null) === placeholder::LAYER_HOLDER;
    }

    /**
     * The graphics state TCPDF believes is current (font, fill and stroke colours, line width
     * and style), as content-stream operators. Written on every boundary line, so whichever
     * stretches of the stream a layer drops, what follows starts from the state TCPDF expects.
     *
     * @return string
     */
    private function layer_state(): string {
        $ops = [];
        if (isset($this->CurrentFont['i'])) {
            $ops[] = sprintf('BT /F%d %F Tf ET', $this->CurrentFont['i'], $this->FontSizePt);
        }
        $ops[] = $this->FillColor;
        $ops[] = $this->DrawColor;
        $ops[] = sprintf('%F w', $this->LineWidth * $this->k);
        $ops[] = $this->linestyleCap;
        $ops[] = $this->linestyleJoin;
        $ops[] = $this->linestyleDash;

        return implode(' ', array_filter($ops, static fn ($op): bool => (string) $op !== ''));
    }

    /**
     * One page's content stream as it is now, whole ('full') or one print layer of it.
     *
     * TCPDF writes one line of content stream per thing it draws, and wraps each laid-out line of
     * text in its own "q ... cm ... Q" shift, so a holder's content can begin or end inside one
     * of those. So the layers are cut by what each stream line does, not only by where it is:
     * a line that paints (text, an image, a filled or stroked path) goes to the layer it was
     * written in -- 'details' between a begin and end mark, 'blank' outside them -- and every
     * other line (q, Q, cm, colours, fonts, clipping, the page set-up) stays in both, so the
     * graphics state and the positions are the same in both layers and the stream stays valid.
     *
     * @param int $page Page number, from 1
     * @param string $layer 'full', 'blank' or 'details'
     * @return string
     * @throws \moodle_exception error:layersplit when a painting line is not self-contained
     */
    public function layer_content(int $page, string $layer): string {
        return self::filter_layer((string) $this->getPageBuffer($page), $layer);
    }

    /**
     * What layer_content() does, on a content stream.
     *
     * @param string $stream A page's content stream
     * @param string $layer 'full', 'blank' or 'details'
     * @return string
     * @throws \coding_exception for an unknown layer
     * @throws \moodle_exception error:layersplit when a painting line is not self-contained
     */
    public static function filter_layer(string $stream, string $layer): string {
        if (!in_array($layer, ['full', 'blank', 'details'], true)) {
            throw new \coding_exception('Unknown print layer: ' . $layer);
        }
        $kept = [];
        foreach (self::classify_lines($stream) as [$line, $paints, $holder]) {
            if ($layer === 'full' || !$paints || ($layer === 'details') === $holder) {
                $kept[] = $line;
            }
        }

        return implode("\n", $kept);
    }

    /**
     * Splits a content stream into lines, each with whether it paints and whether it lies in the
     * holder's marked content. Text strings can hold a newline byte (U+4E0A 上 is 4E 0A in
     * UTF-16BE), so a text-showing operation is joined back into one line first.
     *
     * @param string $stream A page's content stream
     * @return array[] [line, paints, holder] for each line
     * @throws \moodle_exception error:layersplit when a painting line is not self-contained
     */
    private static function classify_lines(string $stream): array {
        $lines = [];
        $pending = '';
        foreach (explode("\n", $stream) as $part) {
            $pending = $pending === '' ? $part : $pending . "\n" . $part;
            if (!self::strings_closed($pending)) {
                continue;
            }
            $lines[] = $pending;
            $pending = '';
        }
        if ($pending !== '') {
            $lines[] = $pending;
        }

        $result = [];
        $depth = 0;
        foreach ($lines as $line) {
            if (preg_match('/ ' . preg_quote(self::LAYER_MARK, '/') . '(page|begin|end)$/', $line, $mark)) {
                if ($mark[1] === 'begin') {
                    $depth++;
                } else if ($mark[1] === 'end') {
                    $depth = max(0, $depth - 1);
                }
                $result[] = [$line, false, false];
                continue;
            }
            $ops = self::operators($line);
            $paints = !in_array('W', $ops, true) && !in_array('W*', $ops, true)
                && array_intersect($ops, self::PAINTING_OPERATORS) && !self::shows_only_spaces($line, $ops);
            if ($paints && !self::is_balanced($ops)) {
                throw new \moodle_exception('error:layersplit', 'confcheckin');
            }
            $result[] = [$line, (bool) $paints, $depth > 0];
        }

        return $result;
    }

    /** @var string[] Content-stream operators that paint or build a path to paint. */
    private const PAINTING_OPERATORS = ['Tj', 'TJ', "'", '"', 'Do', 'sh', 'BI', 'S', 's', 'f', 'F', 'f*', 'B', 'B*',
        'b', 'b*', 're', 'm', 'l', 'c', 'v', 'y', 'h'];

    /**
     * Whether a line's only painting is text made of spaces, which leaves no mark: the static
     * space between two placeholders ("[[lastnamephonetic]] [[firstnamephonetic]]") is drawn only
     * when a value is there, and must not count as static art moving.
     *
     * @param string $line A content-stream line
     * @param string[] $ops Its operators, from operators()
     * @return bool
     */
    private static function shows_only_spaces(string $line, array $ops): bool {
        if (array_diff(array_intersect($ops, self::PAINTING_OPERATORS), ['Tj', 'TJ', "'", '"'])) {
            return false;
        }
        preg_match_all('/\((?:\\\\.|[^\\\\()])*\)/s', $line, $strings);
        $bytes = stripcslashes(implode('', array_map(static fn (string $str): string => substr($str, 1, -1), $strings[0])));

        // A space or no-break space, in one byte (a core font) or two (UTF-16BE, a Unicode font).
        return trim($bytes, "\x00\x20\xa0") === '';
    }

    /**
     * Whether every literal string in a piece of content stream is closed (TCPDF escapes the
     * parentheses and backslashes inside its strings).
     *
     * @param string $text
     * @return bool
     */
    private static function strings_closed(string $text): bool {
        $open = false;
        $length = strlen($text);
        for ($i = 0; $i < $length; $i++) {
            $char = $text[$i];
            if ($open && $char === '\\') {
                $i++;
            } else if ($char === '(' || $char === ')') {
                $open = $char === '(';
            }
        }

        return !$open;
    }

    /**
     * The operators (and operands, which never match an operator name) of a content-stream line,
     * with its strings taken out first: their bytes can look like operators.
     *
     * @param string $line
     * @return string[]
     */
    private static function operators(string $line): array {
        $plain = preg_replace(['/\((?:\\\\.|[^\\\\()])*\)/s', '/<[0-9A-Fa-f\s]*>/'], ' ', $line);
        return preg_split('/[\s\[\]]+/', trim($plain), -1, PREG_SPLIT_NO_EMPTY);
    }

    /**
     * Whether q/Q (graphics state) and BT/ET (text object) pair up in a list of operators.
     *
     * @param string[] $ops
     * @return bool
     */
    private static function is_balanced(array $ops): bool {
        $depth = ['q' => 0, 'BT' => 0];
        foreach ($ops as $op) {
            if ($op === 'q' || $op === 'Q' || $op === 'BT' || $op === 'ET') {
                $kind = ($op === 'q' || $op === 'Q') ? 'q' : 'BT';
                $depth[$kind] += ($op === 'q' || $op === 'BT') ? 1 : -1;
                if ($depth[$kind] < 0) {
                    return false;
                }
            }
        }

        return $depth['q'] === 0 && $depth['BT'] === 0;
    }

    /**
     * A fingerprint of where the page's static art is: each painting line of the blank layer
     * with the transformation matrix in force when it is drawn (the "q ... cm" shifts TCPDF
     * puts around lines and cells), image and graphics-state names numbered out (they follow
     * the order images were first used, which a holder's own QR code changes). Two pages whose
     * static art sits in exactly the same place have the same fingerprint.
     *
     * @param int $page Page number, from 1
     * @return string
     */
    public function static_fingerprint(int $page): string {
        $matrix = [1.0, 0.0, 0.0, 1.0, 0.0, 0.0];
        $stack = [];
        $drawn = [];
        foreach (self::classify_lines((string) $this->getPageBuffer($page)) as [$line, $paints, $holder]) {
            if ($paints) {
                if (!$holder) {
                    $at = implode(' ', array_map(static fn (float $n): string => sprintf('%.3F', $n), $matrix));
                    $drawn[] = $at . ' | ' . preg_replace('#/(I|GS)\d+\b#', '/$1', $line);
                }
                continue;
            }
            $ops = self::operators($line);
            foreach ($ops as $i => $op) {
                if ($op === 'q') {
                    $stack[] = $matrix;
                } else if ($op === 'Q') {
                    $matrix = array_pop($stack) ?? [1.0, 0.0, 0.0, 1.0, 0.0, 0.0];
                } else if ($op === 'cm' && $i >= 6) {
                    [$a, $b, $c, $d, $e, $f] = array_map('floatval', array_slice($ops, $i - 6, 6));
                    [$ma, $mb, $mc, $md, $me, $mf] = $matrix;
                    $matrix = [
                        $a * $ma + $b * $mc, $a * $mb + $b * $md,
                        $c * $ma + $d * $mc, $c * $mb + $d * $md,
                        $e * $ma + $f * $mc + $me, $e * $mb + $f * $md + $mf,
                    ];
                }
            }
        }

        return sha1(implode("\n", $drawn));
    }

    /**
     * Prints only one layer of every page from now on (see layer_content()).
     *
     * @param string|null $layer 'blank', 'details', or null for the whole page
     * @return void
     */
    public function set_print_layer(?string $layer): void {
        $this->printlayer = $layer;
    }

    // phpcs:disable moodle.NamingConventions.ValidFunctionName, PSR2.Methods.MethodDeclaration.Underscore -- TCPDF's name.
    /**
     * Writes the pages out, cut down to the print layer when one is set, and with a bleed, showing
     * the trim or the print shop's sheet (set_shop_boxes()).
     *
     * @return void
     */
    protected function _putpages() {
        // phpcs:enable
        if ($this->printlayer !== null) {
            for ($page = 1; $page <= $this->numpages; $page++) {
                $this->setPageBuffer($page, $this->layer_content($page, $this->printlayer));
            }
            $this->printlayer = null;
        }
        if ($this->trim !== null) {
            for ($page = 1; $page <= $this->numpages; $page++) {
                $this->apply_trim($page);
            }
            $this->trim = null;
        }
        parent::_putpages();
    }
}
