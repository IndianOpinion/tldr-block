<?php

declare(strict_types=1);

namespace IndianOpinion\TldrBlock\Tests\Unit;

use IndianOpinion\TldrBlock\Tests\TestCase;
use IndianOpinion\TldrBlock\Text\Figures;
use IndianOpinion\TldrBlock\Text\Fingerprint;
use IndianOpinion\TldrBlock\Text\SourceText;
use IndianOpinion\TldrBlock\Text\WordCounter;

final class TextTest extends TestCase
{
    /** T2 (case 2). */
    public function testWordCountsAcrossScripts(): void
    {
        self::assertSame(9, WordCounter::count('The quick brown fox, aged 7, jumps over dogs.'));
        // Hindi: combining marks stay with their word.
        self::assertSame(4, WordCounter::count('हिन्दी भाषा बहुत सुंदर'));
        self::assertSame(3, WordCounter::count('தமிழ் மொழி அழகானது'));
        // Japanese without spaces: two characters per word (7 characters).
        self::assertSame(4, WordCounter::count('日本語の文章です'));
        // Mixed: 3 Latin words, 2 Han characters (1 word), 1 Devanagari word.
        self::assertSame(5, WordCounter::count('Delhi news today 新闻 समाचार'));
        self::assertSame(0, WordCounter::count(''));
        self::assertSame(0, WordCounter::count(' , . ; '));
    }

    /** T10 (case 10). */
    public function testSourceTextStripsMarkupAndKeepsCaptions(): void
    {
        $html = '<!-- wp:heading --><h2>Big &amp; small</h2><!-- /wp:heading -->'
            . '<p>First <strong>para</strong>&nbsp;text.</p><script>var x = 1;</script><style>p{}</style>'
            . '[gallery ids="1,2"]<figure><img src="a.jpg"/><figcaption>A caption here</figcaption></figure>'
            . '[note]Inside note[/note]<p>Caf&eacute; &lt;ok&gt;</p>';
        $text = SourceText::fromContent($html);
        self::assertStringContainsString('Big & small', $text);
        self::assertStringContainsString('First para text.', $text);
        self::assertStringContainsString('A caption here', $text);
        self::assertStringContainsString('Inside note', $text);
        self::assertStringContainsString('Café <ok>', $text);
        self::assertStringNotContainsString('var x', $text);
        self::assertStringNotContainsString('p{}', $text);
        self::assertStringNotContainsString('gallery', $text);
        self::assertStringNotContainsString('wp:', $text);
        self::assertStringNotContainsString('<strong>', $text);
    }

    /** T11 (case 11): the title is not part of the fingerprint. */
    public function testTitleIsNotInTheFingerprint(): void
    {
        $id = $this->post(800);
        $before = Fingerprint::of(SourceText::fromContent((string) get_post($id)?->post_content));
        \IndianOpinion\TldrBlock\Tests\Stubs\WpStub::updatePost($id, ['post_title' => 'A completely new title']);
        $after = Fingerprint::of(SourceText::fromContent((string) get_post($id)?->post_content));
        self::assertSame($before->hash(), $after->hash());
    }

    /** T12 (case 12). */
    public function testSketchMatchesFixtureAndShortTexts(): void
    {
        $fp = Fingerprint::of('The council met on Monday and approved the river budget for the coming year after a long debate.');
        self::assertCount(16, $fp->sketch());
        self::assertSame(self::FIXTURE_SKETCH_SHA, hash('sha256', $fp->packedSketch()));
        $two = Fingerprint::of('Two words');
        self::assertCount(2, $two->sketch());
        $long = Fingerprint::of(self::text(1000));
        self::assertCount(128, $long->sketch());
        self::assertLessThan(800, strlen($long->packedSketch()));
        $round = Fingerprint::fromStored($long->hash(), $long->packedSketch());
        self::assertSame($long->sketch(), $round->sketch());
    }

    /** Case 12: empty and tiny texts give usable fingerprints. */
    public function testEmptyAndTinyFingerprints(): void
    {
        $empty = Fingerprint::of('');
        self::assertSame([], $empty->sketch());
        self::assertSame('', $empty->packedSketch());
        self::assertSame(0.0, $empty->distance(Fingerprint::of('')));
        self::assertFalse(Fingerprint::of('')->isMaterialChangeFrom($empty, 0.1));
        $one = Fingerprint::of('Word');
        self::assertCount(1, $one->sketch());
        self::assertSame(1.0, $one->distance($empty));
        self::assertTrue($one->isMaterialChangeFrom($empty, 0.9));
        self::assertTrue(Fingerprint::of('Other')->isMaterialChangeFrom($one, 0.9));
        self::assertFalse(Fingerprint::of('word')->isMaterialChangeFrom($one, 0.1), 'case does not matter');
        $three = Fingerprint::of('one two three');
        self::assertCount(1, $three->sketch());
        $stored = Fingerprint::fromStored($empty->hash(), '');
        self::assertSame(0.0, $stored->distance($empty));
        $junk = Fingerprint::fromStored('abc', 'not base64!');
        self::assertSame([], $junk->sketch());
        // Punctuation only: no words, but a different exact hash.
        self::assertSame([], Fingerprint::of('!!! ...')->sketch());
    }

    public const FIXTURE_SKETCH_SHA = '9a366b1253b605f86488d9324b5682d1286d5874629c9878eb6e76055f939dcd';

    /** T13 (case 13). */
    public function testMaterialChangeThreshold(): void
    {
        $base = self::text(1000, 3);
        $fp = Fingerprint::of($base);
        $oneWord = (string) preg_replace('/^(\w+)/', 'changed', $base);
        self::assertFalse(Fingerprint::of($oneWord)->isMaterialChangeFrom($fp, 0.10));
        $added = $base . "\n\n" . self::text(150, 99);
        self::assertTrue(Fingerprint::of($added)->isMaterialChangeFrom($fp, 0.10));

        // Ten small edits: none material alone against the previous save,
        // but material together against the generated-from sketch.
        $current = $base;
        $prev = $fp;
        $materialAlone = 0;
        for ($i = 0; $i < 10; $i++) {
            $current .= "\n\n" . self::text(18, 200 + $i);
            $now = Fingerprint::of($current);
            if ($now->isMaterialChangeFrom($prev, 0.10)) {
                $materialAlone++;
            }
            $prev = $now;
        }
        self::assertSame(0, $materialAlone);
        self::assertTrue(Fingerprint::of($current)->isMaterialChangeFrom($fp, 0.10));
        self::assertFalse(Fingerprint::of($base)->isMaterialChangeFrom($fp, 0.10));
    }

    /** T14 (case 14). */
    public function testOwnBlockAndShortcodeLeaveFingerprintUnchanged(): void
    {
        $html = self::html(self::text(300));
        $fp = Fingerprint::of(SourceText::fromContent($html));
        $withBlock = '<!-- wp:tldr-block/summary {"heading":"Key points"} /-->' . $html;
        $withShortcode = '[tldr heading="In short"]' . $html . '[tldr]';
        self::assertSame($fp->hash(), Fingerprint::of(SourceText::fromContent($withBlock))->hash());
        self::assertSame($fp->hash(), Fingerprint::of(SourceText::fromContent($withShortcode))->hash());
        self::assertTrue(SourceText::containsOwnMarkup($withBlock));
        self::assertTrue(SourceText::containsOwnMarkup($withShortcode));
        self::assertFalse(SourceText::containsOwnMarkup($html));
    }

    /** T15 (case 15) at the text level. */
    public function testTruncationCutsAtParagraphBreak(): void
    {
        $text = self::text(7000);
        self::assertGreaterThan(40000, mb_strlen($text));
        [$cut, $truncated] = SourceText::truncate($text, 30000);
        self::assertTrue($truncated);
        self::assertLessThanOrEqual(30000, mb_strlen($cut));
        self::assertStringEndsWith('.', $cut);
        self::assertStringStartsWith($cut, $text);
        self::assertSame("\n\n", substr($text, strlen($cut), 2));
        [$same, $t2] = SourceText::truncate('short text', 30000);
        self::assertFalse($t2);
        self::assertSame('short text', $same);
        // No paragraph break: cut at a sentence end.
        [$s, $t3] = SourceText::truncate('One. Two three. Four five six seven', 20);
        self::assertTrue($t3);
        self::assertSame('One. Two three.', $s);
    }

    /** T41 (case 41). */
    public function testFigureCheck(): void
    {
        $source = 'The plan costs 1,200 crore and covers ४५ districts. Growth was 3.5 percent.';
        self::assertSame(['9'], Figures::unverified(['It costs 1200 crore.', 'It covers 45 districts and 9 towns.', 'Growth 3.5 percent.'], $source));
        self::assertSame([], Figures::unverified(['४५ districts, 1,200 crore'], $source));
        self::assertSame('45', Figures::normalise('४५'));
        self::assertSame('120000', Figures::normalise('1,20,000'));
    }

    /**
     * Case 41: digits glued after letters belong to a name, not a figure,
     * except an amount written straight after a currency code.
     */
    public function testFigureCheckSkipsDigitsInsideNames(): void
    {
        // From the issue.
        self::assertSame([], Figures::extract('COVID19 cases rose and iPhone16 launched'));
        self::assertSame([], Figures::unverified(['COVID19 cases rose sharply'], 'Covid cases rose sharply in the city.'));
        self::assertSame([], Figures::unverified(['Rs 1,00,000 crore'], 'It set aside 100000 crore.'));
        // A name no longer verifies against an unrelated number.
        self::assertSame(['16'], Figures::unverified(['16 phones, iPhone16'], 'The iPhone launched.'));
        self::assertSame([], Figures::extract('G20 summit on H5N1 and the A320neo'));
        // A digit after a separator inside a name is not a figure either.
        self::assertSame([], Figures::extract('model X1,5 and v2.0'));

        // Real figures glued to symbols, units or currency codes still count.
        self::assertSame(['500'], Figures::extract('a Rs500 fee'));
        self::assertSame(['500'], Figures::extract('a Rs.500 fee'));
        self::assertSame(['100000'], Figures::extract('INR1,00,000 each'));
        self::assertSame(['500'], Figures::extract('₹500 a month'));
        self::assertSame(['5'], Figures::extract('$5bn deal'));
        self::assertSame(['10'], Figures::extract('a 10km road'));
        self::assertSame(['5'], Figures::extract('5G towers'));
        self::assertSame(['2', '19'], Figures::extract('2nd wave, 19th day'));
        self::assertSame(['45'], Figures::extract('४५ जिले'));
        // Only a whole currency code counts: "Hrs500" is not "Rs500".
        self::assertSame([], Figures::extract('Hrs500'));
    }

    /**
     * Case 41: only scripts that put spaces between words glue digits to a
     * name. In Chinese, Japanese, Korean and Thai a figure follows a
     * character directly and is still checked.
     */
    public function testFigureCheckKeepsFiguresInScriptsWithoutSpaces(): void
    {
        self::assertSame(['100'], Figures::extract('共有100人死亡'));
        self::assertSame(['100'], Figures::unverified(['共有100人死亡'], '共有200人死亡'));
        self::assertSame(['2026', '12', '5'], Figures::extract('2026年12月5日'));
        self::assertSame(['5'], Figures::unverified(['2026年12月5日に発表'], '2026年12月6日に発表'));
        self::assertSame(['3'], Figures::extract('死者は3人'));
        self::assertSame(['5'], Figures::extract('增长了5%'));
        self::assertSame(['1.5'], Figures::extract('重さ1.5kg'));
        self::assertSame(['100'], Figures::extract('총100명'));
        self::assertSame(['500'], Figures::extract('ราคา500บาท'));
    }

    /** Case 41: South Asian currency short forms glued to an amount, and sizes. */
    public function testFigureCheckReadsGluedCurrencyAndSizes(): void
    {
        self::assertSame(['500'], Figures::extract('रु500 जुर्माना'));
        self::assertSame(['500'], Figures::extract('रू500'));
        self::assertSame(['500', '5000', '200'], Figures::extract('PKR500, Tk5000 and Rp200'));
        self::assertSame(['500'], Figures::extract('LKR500 or NPR500 or BDT500'));
        self::assertSame(['10', '20'], Figures::extract('a 10x20 room'));
        // A comma after a name, then a figure with a unit: the figure counts.
        self::assertSame(['256'], Figures::extract('iPhone16,256GB'));
    }

    /**
     * Case 41: a fiscal or calendar period is a figure. A wrong year or
     * quarter in a summary is a factual error, so it must be checked.
     */
    public function testFigureCheckReadsFiscalPeriods(): void
    {
        self::assertSame(['25'], Figures::unverified(['FY25 profit rose'], 'Its FY24 profit rose.'));
        self::assertSame([], Figures::unverified(['FY24 profit rose'], 'Its FY24 profit rose.'));
        self::assertSame(['24'], Figures::extract('FY24 profit'));
        self::assertSame(['2025'], Figures::extract('FY2025 results'));
        self::assertSame(['3'], Figures::extract('Q3 results'));
        self::assertSame(['1'], Figures::extract('H1 revenue'));
        self::assertSame(['25'], Figures::extract('CY25 outlook'));
        self::assertSame(['3', '25'], Figures::extract('Q3FY25 results'));
        self::assertSame(['24', '25'], Figures::extract('FY24-25 budget'));
        // Upper case, whole word, and only the digit counts a period has.
        self::assertSame([], Figures::extract('fy24 profit'));
        self::assertSame([], Figures::extract('Audi Q7 launch'));
        self::assertSame([], Figures::extract('H1B visa and H5N1'));
        self::assertSame([], Figures::extract('FY245 and XFY24 codes'));
        self::assertSame([], Figures::extract('Q3.5 build'));
    }

    /** QA review: a second glued amount in a comma list still counts. */
    public function testFigureCheckReadsBothAmountsInACommaList(): void
    {
        self::assertSame(['500', '600'], Figures::extract('Rs500,Rs600'));
    }

    /** T74 (section 9): reported, not a hard failure on slow runners. */
    public function testFingerprintPerformance(): void
    {
        $text = self::text(10000);
        $start = hrtime(true);
        Fingerprint::of($text);
        $ms = (hrtime(true) - $start) / 1e6;
        fwrite(STDERR, sprintf("\nfingerprint of 10000 words: %.2f ms\n", $ms));
        self::assertLessThan(2000, $ms);
    }
}
