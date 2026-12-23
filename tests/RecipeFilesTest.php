<?php

declare(strict_types=1);

namespace MealPlanner\Tests;

/** Recipes that are PDFs or Word files instead of Google Docs. The files in fixtures/files are invented recipes, printed from a browser. */
final class RecipeFilesTest extends AppTestCase
{
    use ReviewsRecipes;

    private const WORD = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    public function testAPdfWithColumnsAcrossTwoPagesBecomesAListOfIngredients(): void
    {
        $recipe = $this->loadPdf('Smoky Bean Stew Recipe.pdf', 'two-columns-two-pages', 'Smoky Bean Stew');

        self::assertSame([
            ['olive oil', '2 tablespoons'],
            ['onion', '1 large'],
            ['garlic cloves', '3'],
            ['white beans (preferably Cannellini beans)', '2 (15-ounce) cans'],
            ['ripe tomatoes', '1 pound'],
            ['smoked paprika', '1 teaspoon'],
            ['vegetable or chicken stock', '4 cups'],
            ['kale, stems removed and leaves torn', '1 small bunch'],
            ['bay leaf', '1'],
            ['pearl barley', '½ cup'],
            ['Salt', ''],
            ['pepper', ''],
            ['walnuts', '¾ cup'],
            ['grated hard cheese', '¼ cup, plus more for serving'],
            ['lemon', '1'],
            ['Parsley leaves', ''],
        ], array_slice($this->ingredients($recipe), 0, 16));
        // The introduction only says that some people add it.
        self::assertNotContains('bacon', array_column($this->ingredients($recipe), 0));

        $text = $this->browser->get($recipe)->body;
        self::assertStringContainsString('Some people start it with bacon', $text, 'The text itself is complete.');
        self::assertStringContainsString("soft and starting to turn golden at the edges, about ten minutes.\nStep 2", $text);
        self::assertLessThan(strpos($text, 'Step 1'), strpos($text, 'Parsley leaves'), 'The whole list comes before the steps.');
        self::assertStringNotContainsString('Private Notes', $text);
        self::assertStringContainsString('href="https://drive.google.com/file/d/Smoky-Bean-Stew-Recipe-pdf/view"', $text);
    }

    public function testAPdfWithEvenlySpacedLinesKeepsEachIngredientApart(): void
    {
        $recipe = $this->loadPdf('Chickpea Wraps.pdf', 'meal-plan-page', 'Chickpea Wraps');

        self::assertSame([
            ['cooked chickpeas', '2 cups'],
            ['tahini', '4 tablespoons'],
            ['cumin', '1 teaspoon'],
            ['sea salt', 'to taste'],
            ['ground black pepper', 'to taste'],
            ['red bell pepper', '1, optional'],
            ['lettuce leaves, for wrapping', ''],
        ], $this->ingredients($recipe));
        self::assertStringNotContainsString('chickpeaawraps', $this->browser->get($recipe)->body, "A label too small to read isn't text.");
    }

    public function testAPdfFromAnotherProgramIsRead(): void
    {
        $recipe = $this->loadPdf('Rice', self::simplePdf(['1 cup rice', '\\275 cup caf\\351 cr\\350me \\(cold\\)', '2 eggs']), 'Rice');

        self::assertStringContainsString("1 cup rice\n½ cup café crème (cold)\n2 eggs", $this->browser->get($recipe)->body);
    }

    public function testAWordFileIsRead(): void
    {
        $this->google->putFile('rolls-1', 'Cinnamon Rolls.docx', self::WORD, self::wordFile(
            '<w:p><w:r><w:t>Cinnamon rolls</w:t></w:r></w:p>'
            . '<w:p><w:r><w:t xml:space="preserve">2 cups </w:t></w:r><w:r><w:t>flour &amp; bran</w:t></w:r></w:p>'
            . '<w:p><w:pPr><w:tabs><w:tab w:val="left"/></w:tabs></w:pPr><w:r><w:t>1</w:t><w:tab/><w:t>egg</w:t><w:br/><w:t>milk</w:t></w:r></w:p>',
        ));
        $this->browser->post('/recipes/refresh');
        $page = $this->browser->get($this->addressOf('Cinnamon Rolls'));

        self::assertStringContainsString("Cinnamon rolls\n2 cups flour &amp; bran\n1 egg\nmilk", $page->html);
        self::assertStringContainsString('href="https://drive.google.com/file/d/rolls-1/view"', $page->body);
    }

    public function testAFileWithoutTextIsLoadedForSomeoneToFillInAndDoesNotStopARefresh(): void
    {
        $this->google->putFile('scan', 'Pie.pdf', 'application/pdf', self::fixture('picture-only'));
        $this->google->putFile('broken', 'Broken.pdf', 'application/pdf', '%PDF-1.4 nonsense << /Type /Catalog [ ( 1 0 obj');
        $this->google->putFile('cut', 'Cut short.pdf', 'application/pdf', substr(self::fixture('meal-plan-page'), 0, 9000));
        $this->google->putFile('not-word', 'Not Word.docx', self::WORD, 'nonsense');

        $this->browser->post('/recipes/refresh');
        $list = $this->browser->get('/recipes')->body;

        self::assertStringContainsString('Last complete refresh: just now', $list);
        self::assertSame(['Broken', 'Cut short', 'Not Word', 'Pie'], $this->lists()[0]);
        self::assertStringContainsString("The app couldn't find any text in this file", $this->browser->get($this->addressOf('Pie'))->body);
        self::assertStringContainsString('No ingredients were recognised', $this->browser->get($this->addressOf('Pie') . '/review')->body);
    }

    public function testFilesTooLargeToReadAreNamed(): void
    {
        $this->google->putFile('huge', 'Cookbook.pdf', 'application/pdf', self::fixture('meal-plan-page'), ['size' => 30_000_000]);
        $this->google->put('doc', 'Soup', 'Soup text');

        $this->browser->post('/recipes/refresh');
        $body = $this->browser->get('/recipes')->body;

        self::assertStringContainsString("couldn't be read: Cookbook", $body);
        self::assertSame(['Soup'], $this->lists()[0]);
        self::assertNotContains('/drive/v3/files/huge', array_column($this->google->requests(), 'path'));
    }

    public function testAnUnchangedPdfIsNotReadAgainAndAReviewedOneCanBePlanned(): void
    {
        $recipe = $this->loadPdf('Chickpea Wraps.pdf', 'meal-plan-page', 'Chickpea Wraps');
        self::assertSame(1, $this->google->textsRead());

        self::assertSame($recipe, $this->browser->post("$recipe/review", $this->form($recipe))->redirectsTo());
        $this->browser->post('/recipes/refresh');

        self::assertSame(1, $this->google->textsRead());
        self::assertSame([[], ['Chickpea Wraps']], $this->lists());
    }

    /** @param string $file the name of a fixture, or a whole PDF */
    private function loadPdf(string $name, string $file, string $shownAs): string
    {
        $bytes = str_starts_with($file, '%PDF') ? $file : self::fixture($file);
        $this->google->putFile(trim(preg_replace('~\W+~', '-', $name), '-'), $name, 'application/pdf', $bytes);
        $this->browser->post('/recipes/refresh');
        return $this->addressOf($shownAs);
    }

    private static function fixture(string $name): string
    {
        return file_get_contents(__DIR__ . "/fixtures/files/$name.pdf");
    }

    /**
     * A PDF as older programs write them: a plain font, its objects packed together, and no usable index.
     *
     * @param list<string> $lines
     */
    private static function simplePdf(array $lines): string
    {
        $code = gzcompress("BT /F1 12 Tf 72 700 Td 14 TL\n" . implode("\n", array_map(static fn (string $line) => "($line) Tj T*", $lines)) . "\nET");
        $objects = [
            1 => '<</Type/Catalog/Pages 2 0 R>>',
            2 => '<</Type/Pages/Kids[3 0 R]/Count 1/Resources<</Font<</F1 4 0 R>>>>>>',
            3 => '<</Type/Page/Parent 2 0 R/Contents 5 0 R>>',
            4 => '<</Type/Font/Subtype/Type1/BaseFont/Helvetica/Encoding/WinAnsiEncoding>>',
        ];
        $index = $packed = '';
        foreach ($objects as $number => $object) {
            $index .= "$number " . strlen($packed) . ' ';
            $packed .= "$object ";
        }
        $pack = gzcompress($index . $packed);
        return "%PDF-1.5\n5 0 obj\n<</Filter/FlateDecode/Length " . strlen($code) . ">>\nstream\n$code\nendstream\nendobj\n"
            . '6 0 obj <</Type/ObjStm/N 4/First ' . strlen($index) . '/Filter/FlateDecode/Length ' . strlen($pack) . ">>\nstream\n$pack\nendstream\nendobj\n%%EOF";
    }

    private static function wordFile(string $body): string
    {
        $path = tempnam(sys_get_temp_dir(), 'word');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', "<?xml version=\"1.0\"?><w:document><w:body>$body</w:body></w:document>");
        $zip->close();
        $bytes = file_get_contents($path);
        unlink($path);
        return $bytes;
    }
}
