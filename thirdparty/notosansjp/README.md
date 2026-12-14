# Bundled font: Noto Sans JP (Regular and Bold)

Two TCPDF-embedded-font conversions of Noto Sans JP, used by
`classes/local/pdf_generator.php` for all four PDF template types
(badge/ticket/receipt/certificate):

| Files | Weight | Registered as |
|---|---|---|
| `notosansjp.php`, `.z`, `.ctg.z` | Regular (wght=400) | `notosansjp`, styles '' and 'I' |
| `notosansjpb.php`, `.z`, `.ctg.z` | Bold (wght=700) | `notosansjp`, styles 'B' and 'BI' |

Japanese template content renders correctly instead of as mojibake (Moodle's
`pdf` wrapper, `lib/pdflib.php`, otherwise falls back to TCPDF's Latin-only
Helvetica), and `<strong>`, `<b>` and headings print in true bold. There is
no italic weight: italic markup prints upright.

**License**: SIL Open Font License 1.1 (see `OFL.txt` in this directory) --
explicitly permissive for embedding and redistribution, including in GPL
software. Noto Sans CJK/JP is a Google/Adobe collaboration (Adobe's Source
Han Sans design); the OFL.txt copyright notice referencing Adobe is
expected, not a licensing error. Both weights come from the same font file
under the same `OFL.txt`.

**Source**: [Noto Sans JP](https://github.com/google/fonts/tree/main/ofl/notosansjp)
(Google Fonts), the variable-weight `NotoSansJP[wght].ttf`. Google Fonts
does not publish static TTFs for this family, so each static instance was
extracted with `fonttools` (Regular 2026-07-27, Bold 2026-12-14 with
fonttools 4.66.1):

```
fonttools varLib.instancer --update-name-table \
    -o NotoSansJP-Regular.ttf 'NotoSansJP[wght].ttf' wght=400
fonttools varLib.instancer --update-name-table \
    -o notosansjpb.ttf 'NotoSansJP[wght].ttf' wght=700
```

(`--update-name-table` is required -- without it the font's name table keeps
referencing the variable font's default named instance, which for this
family is Thin, even though the outlines themselves are correctly pinned.)

**Conversion to TCPDF format**: via TCPDF's own `TCPDF_FONTS::addTTFfont()`
(`lib/tcpdf/include/tcpdf_fonts.php`), run once against each static TTF:

```php
require_once($CFG->libdir . '/pdflib.php');
\TCPDF_FONTS::addTTFfont('/path/to/NotoSansJP-Regular.ttf', 'TrueTypeUnicode', '', 32, '/path/to/output/');
\TCPDF_FONTS::addTTFfont('/path/to/notosansjpb.ttf', 'TrueTypeUnicode', '', 32, '/path/to/output/');
```

Each produced the standard three-file TCPDF custom font: a `.php` font
definition (metrics), a `.z` compressed font program and a `.ctg.z`
compressed character-to-glyph map. The Regular output was renamed to
`notosansjp.*`; the Bold TTF was named `notosansjpb.ttf` so the output came
out as `notosansjpb.*` (TCPDF's own suffix convention for a bold style).

**Size in a PDF**: TCPDF embeds only the glyphs a document uses (font
subsetting, on by default), so the 3.3 MB `.z` files are not copied into each
PDF.
