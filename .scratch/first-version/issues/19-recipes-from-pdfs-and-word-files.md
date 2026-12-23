# 19: Read recipes from PDFs and Word files

Status: resolved
Blocked by: 06 (Read recipes from Google Drive)

Spec: `.scratch/first-version/spec.md`. User stories: 8, 14, 18. Requested by the owner on 2026-12-23, after the first version: most of the recipe folder is PDFs, which the app skipped.

## What to build

A refresh loads PDFs and Word files (.docx) from the recipe folder like Google Docs. Many of the PDFs have the ingredients in a column beside the steps, so the text has to come out in reading order, with each ingredient on one line.

## Acceptance criteria

- [x] PDFs and Word files directly inside the folder are loaded, reviewed and suggested like other recipes, still with view-only access
- [x] Columns are read one after the other, including across pages, and wrapped lines are joined
- [x] The recipe's name leaves out ".pdf", ".docx" and the "Recipe" at the end of a printed page's name
- [x] The link opens the original file
- [x] A file without readable text, such as a scan or a damaged file, is loaded empty with an explanation and doesn't stop a refresh
- [x] A file over 10 MB is named and not downloaded
- [x] Nothing new has to be installed on the server
- [x] Tests use invented recipes only

## Comments

2026-12-23: Built. `PdfFile` finds the text and its position, and `PdfText` puts it in order. Checked by hand against 18 of the owner's PDFs, which aren't in the repository, and against thousands of damaged files. Not yet tried on DreamHost.

Choices:

- When a recipe has headings for both its ingredients and its steps, the ingredient draft ignores the introduction. Recipe sites use it to suggest extras, such as bacon. The introduction still shows in the recipe's text.
- One file is one recipe. When a page holds two, their ingredients are drafted together, and a person removes one set in the review.
- Photos, older Word files (.doc), and text inside scans aren't read.
- If the PDF reading improves later, files already loaded aren't read again unless their Drive version changes. A database change that sets `drive_version` to 0 would make them.

2026-12-23: For a PDF with two recipes, the owner was advised to copy the file in Drive, one copy for each recipe, and remove the other's ingredients in the review. About five files need it. Splitting automatically was advised against, because a wrong guess could put an ingredient in the wrong recipe. If there are many more, a "split this recipe" button, where a person chooses the place, would be the next step.
