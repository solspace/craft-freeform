# Survey PDF renderer parity

This manual comparison renders the same survey PNG through the legacy TCPDF controller and the production Dompdf renderer. Both use the same A4 page size, margins, fixed-height image slicing, and printable-height limit. The Dompdf renderer preserves the aspect ratio when a rounded-up slice exceeds the printable height.

## Run the comparison

Use PHP with GD and Poppler's `pdftoppm`. The Python verifier uses Pillow, NumPy, and pypdf. For the synthetic comparison, point `FREEFORM_PDF_AUTOLOAD` at a Composer installation with Craft, Dompdf, and TCPDF available. The harness loads the former controller from Git for the baseline.

```sh
output=$(mktemp -d)
git show f9755b9be:packages/plugin/src/Bundles/Form/Types/Surveys/Controllers/ExportController.php > "$output/legacy-export.php"
FREEFORM_PDF_AUTOLOAD=/path/to/legacy/vendor/autoload.php \
  FREEFORM_TCPDF_CONTROLLER="$output/legacy-export.php" \
  php -d memory_limit=768M packages/plugin/src/Tests/Manual/SurveyPdfParity/render.php "$output"
python3 packages/plugin/src/Tests/Manual/SurveyPdfParity/verify.py "$output"
```

The script saves the source PNGs and both sets of PDFs. The verifier checks page count and size, image position and scaling, and every visible pixel against the corresponding source rows. It also renders every page at 300 dpi for visual comparison.

## Repeat against a live survey

Set aside the TCPDF download from **Survey Results → Export as PDF** as `current/live.pdf` and its browser capture as `live.png` in a fresh output directory. The legacy export action writes the capture as `survey_*.png` in PHP's temporary directory. Download the same survey with the Dompdf export action active and save it as `candidate/live.pdf`. Run the verifier on the pair.

```sh
python3 packages/plugin/src/Tests/Manual/SurveyPdfParity/verify.py --live "$output"
```

For a renderer-only check, generate the candidate with `php -d memory_limit=768M packages/plugin/src/Tests/Manual/SurveyPdfParity/render.php --candidate "$output"`. If the baseline has an author, pass the same name after `"$output"`. Live verification allows one alpha level of rounding from the browser PNG through GD and still requires matching embedded pixels between the two PDFs.

## Observed results

Tested with TCPDF 6.11.4 and Dompdf 3.1.6. Fixtures contain small labels, bars, thin rules, and marks immediately around the expected page breaks.

| Fixture | Source size | TCPDF pages | Dompdf pages |
| --- | ---: | ---: | ---: |
| Standard | 1,200 × 8,867 | 6 | 6 |
| High density with transparency | 2,160 × 19,079 | 7 | 7 |
| One-pixel final page | 1,000 × 4,216 | 4 | 4 |
| Rounded-up slice | 1,001 × 1,577 | 2 | 2 |

All source rows and visible image pixels, including alpha, matched on all 19 synthetic pages. Image placement and scaling matched within 0.001 PDF point. The largest whole-page pixel difference at 300 dpi was 0.026%, at the top and bottom page rules. Both renderers kept the existing fixed-position page splits, including breaks through a question and the almost-empty final page when a single row spills over.

For the live Craft QA survey (11 questions, 130 responses), both PDFs downloaded through the browser had three A4 pages and preserved all 11,300 capture rows with matching embedded pixels. The maximum placement difference was 0.000381 PDF point. At 300 dpi, the largest whole-page pixel difference was 0.026%, confined to the top and bottom page rules.
