# Survey PDF renderer parity

This manual comparison runs the existing survey export action with a synthetic PNG request. It also renders each PNG with a Dompdf canvas prototype using the existing A4 page size, margins, and fixed-height image slicing. The export action and Composer requirements stay in use.

## Run the comparison

Use the repository's Composer dependencies, PHP with GD, and Poppler's `pdftoppm`. The Python verifier uses Pillow, NumPy, and pypdf.

```sh
output=$(mktemp -d)
php -d memory_limit=768M packages/plugin/src/Tests/Manual/SurveyPdfParity/render.php "$output"
python3 packages/plugin/src/Tests/Manual/SurveyPdfParity/verify.py "$output"
```

The script saves the source PNGs and both sets of PDFs. The verifier checks page count and size, image position and scaling, and every visible pixel against the corresponding source rows. It also renders every page at 300 dpi for visual comparison.

## Observed results

Tested with TCPDF 6.11.4 and Dompdf 3.1.6. Fixtures contain small labels, bars, thin rules, and marks immediately around the expected page breaks.

| Fixture | Source size | TCPDF pages | Dompdf pages |
| --- | ---: | ---: | ---: |
| Standard | 1,200 × 8,867 | 6 | 6 |
| High density with transparency | 2,160 × 19,079 | 7 | 7 |
| One-pixel final page | 1,000 × 4,216 | 4 | 4 |

All source rows and visible image pixels, including alpha, matched on all 17 pages. Image placement and scaling matched within 0.001 PDF point. The largest whole-page pixel difference at 300 dpi was 0.026%, at the top and bottom page rules. Both renderers kept the existing fixed-position page splits, including breaks through a question and the almost-empty final page when a single row spills over.

This comparison exercises the server renderer with synthetic survey captures. Check the download from a real long survey in Craft before switching the production export.
