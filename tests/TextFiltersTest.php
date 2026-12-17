<?php declare(strict_types=1);

use GalacticShrine\Odyssey\Environment\Environment;
use GalacticShrine\Odyssey\Exception\TemplateException;
use GalacticShrine\Odyssey\Loader\ArrayLoader;
use GalacticShrine\Odyssey\Plugin\PluginManager;
use GalacticShrine\Odyssey\Runtime\Markup;
use PHPUnit\Framework\TestCase;

final class TextFiltersTest extends TestCase {

    private Environment $Engine;

    protected function setUp(): void {

        $this->Engine = new Environment(new ArrayLoader());
    }

    public function testReplaceIsLiteralCaseSensitiveAndDoesNotRescanInsertedText(): void {

        $Template = '{{ text|replace(search, replacement) }}';
        foreach ([
            ['a.A.a', '.', '!', 'a!A!a'],
            ['café Café café', 'café', 'thé', 'thé Café thé'],
            ['🍏🍏', '🍏', '🍏🍎', '🍏🍎🍏🍎'],
            ['x-a-x', 'x-', '', 'a-x'],
            ['0', '0', '$1', '$1'],
            ['same', '', 'ignored', 'same'],
            ['', 'x', 'a', ''],
        ] as [$Value, $Search, $Replacement, $Expected]) {
            self::assertSame($Expected, $this->Engine->RenderString($Template, [
                'text' => $Value, 'search' => $Search, 'replacement' => $Replacement,
            ]));
        }
    }

    public function testCapitalizeChangesTheFirstCharacterAndLowercasesTheRest(): void {

        $Unicode = function_exists('mb_strtolower') || extension_loaded('intl');
        foreach ([
            ['aBC DEF', 'Abc def'],
            ["e\u{301}COLE", "E\u{301}cole"],
            ['éTÉ', $Unicode ? 'Été' : 'étÉ'],
            ['пРИВЕТ', $Unicode ? 'Привет' : 'пРИВЕТ'],
            ['東京', '東京'],
            ['👩🏿‍🚀 SPACE', '👩🏿‍🚀 space'],
            ['', ''],
        ] as [$Value, $Expected]) {
            self::assertSame($Expected, $this->Engine->RenderString('{{ value|capitalize }}', ['value' => $Value]));
        }
    }

    public function testTruncateAt120IncludesTheSuffixWithoutSplittingGraphemes(): void {

        self::assertSame(str_repeat('x', 119) . '…', $this->Engine->RenderString(
            '{{ text|truncate }}', ['text' => str_repeat('x', 121)]));

        foreach (["e\u{301}", '👨‍👩‍👧‍👦', '👍🏽', '🇫🇷', '👩🏿‍🚀', '🏳️‍🌈', '1️⃣', '界'] as $Cluster) {
            $Prefix = str_repeat('a', 118) . $Cluster;
            $Exact = $Prefix . 'x';
            $Template = '{{ text|truncate(120) }}';
            self::assertSame($Exact, $this->Engine->RenderString($Template, ['text' => $Exact]));
            self::assertSame($Prefix . '…', $this->Engine->RenderString($Template, ['text' => $Exact . 'y']));
            self::assertSame($Exact, $this->Engine->RenderString('{{ text|truncate(120, "") }}', ['text' => $Exact . 'y']));
            self::assertSame(str_repeat($Cluster, 119) . '…', $this->Engine->RenderString(
                $Template, ['text' => str_repeat($Cluster, 121)]));
        }
    }

    public function testTruncateHandlesShortInputsAndCustomSuffixes(): void {

        foreach ([
            ['abcdef', 0, '…', ''],
            ['abc', 1, '…', '…'],
            ['abc', 1, '🇫🇷x', '🇫🇷'],
            ['abcdef', 3, '👨‍👩‍👧‍👦…', 'a👨‍👩‍👧‍👦…'],
            ['abcdef', 4, '...', 'a...'],
            ['abc', 3, 'longer', 'abc'],
            ['😀', PHP_INT_MAX, '…', '😀'],
            ['', 2, '…', ''],
        ] as [$Value, $Limit, $Suffix, $Expected]) {
            self::assertSame($Expected, $this->Engine->RenderString('{{ text|truncate(limit, suffix) }}', [
                'text' => $Value, 'limit' => $Limit, 'suffix' => $Suffix,
            ]));
        }
        $this->expectException(TemplateException::class);
        $this->Engine->RenderString('{{ "abc"|truncate(-1) }}');
    }

    public function testSlugKeepsNonLatinScriptsAndCollapsesSeparators(): void {

        $Accents = function_exists('mb_strtolower') ? 'été-à-são-paulo' : 'Été-à-são-paulo';
        foreach ([
            ['  Hello / WORLD__42... ', 'hello-world-42'],
            ['東京 🗺️ العربية ١٢', '東京-العربية-١٢'],
            ['../x?y=1#test', 'x-y-1-test'],
            ['👩🏿‍🚀 🎉 ---', ''],
            ['Été à São-Paulo', extension_loaded('intl') ? 'ete-a-sao-paulo' : $Accents],
            ["Cafe\u{301} du Monde", extension_loaded('intl') ? 'cafe-du-monde' : "cafe\u{301}-du-monde"],
            ['', ''],
        ] as [$Value, $Expected]) {
            self::assertSame($Expected, $this->Engine->RenderString('{{ text|slug }}', ['text' => $Value]));
        }
    }

    public function testAliasesComposeWithExistingFiltersAndUseTheSameCallbacks(): void {

        self::assertSame('bon-jour', $this->Engine->RenderString(
            '{{ "BON_JOUR"|Rem_placer("_", " ")|Capitaliser|Tronquer(8)|SegmentUrl }}'));
        self::assertSame('HELLO', $this->Engine->RenderString(
            '{{ "HELLO!"|RE_PLACE("!", "")|cap_italize|TRUN_CATE(5)|s_Lug|Majuscule }}'));
        self::assertSame('ok', $this->Engine->RenderString('{{ null|slug|Par_Defaut("ok") }}'));
        self::assertSame('abc', $this->Engine->RenderString('{{ "abc"|truncate }}'));
    }

    public function testNamesAreReservedBeforeAndAfterPluginAttachment(): void {

        $Callback = static fn () => 'overwritten';
        foreach (['RE_place', 'Remplacer', 'Capitalize', 'CAPITALISER', 'Truncate', 'Tronquer', 'S_LUG', 'segmentUrl'] as $Name) {
            $Plugins = new PluginManager();
            try {
                $Plugins->Register('test', ['free' => $Callback], true, ['free' => [$Name]]);
                self::fail('A native identifier was claimed by a plugin.');
            } catch (InvalidArgumentException) {
                self::assertSame([], $Plugins->Catalog());
            }
            $Engine = new Environment(new ArrayLoader(), Plugins: $Plugins);
            try {
                $Engine->RegisterFilter('free', $Callback, ['extra', $Name]);
                self::fail('An alias shadowed a native identifier.');
            } catch (InvalidArgumentException) {
                $Engine->RegisterFilter('free', static fn ($Value) => $Value, ['extra']);
                self::assertSame('abc', $Engine->RenderString('{{ "ABC"|extra|slug }}'));
            }
        }
    }

    public function testTextResultsAreEscapedEvenWhenTheInputWasTrustedMarkup(): void {

        $Text = new Markup('<b>X</b>');
        self::assertSame('&lt;b&gt;x&lt;/b&gt;', $this->Engine->RenderString('{{ v|capitalize }}', ['v' => $Text]));
        self::assertSame('&lt;b&gt;X&lt;/b&gt;', $this->Engine->RenderString('{{ v|truncate(120) }}', ['v' => $Text]));
        self::assertSame('a&lt;img&gt;', $this->Engine->RenderString('{{ "abcdefgh"|truncate(6, "<img>") }}'));
        self::assertSame('<p title="&quot;&gt;&lt;i&gt;">', $this->Engine->RenderString(
            '<p title="{{ "x"|replace("x", payload) }}">', ['payload' => '"><i>']));
        self::assertSame('b-x-b', $this->Engine->RenderString('{{ v|slug }}', ['v' => $Text]));
    }

    public function testInvalidUtf8IsRejectedWithoutExposingTheInput(): void {

        foreach (['capitalize', 'replace("a", "b")', 'truncate(1)', 'slug'] as $Expression) {
            try {
                $this->Engine->RenderString('{{ value|' . $Expression . ' }}', ['value' => "private\xFF"]);
                self::fail('Invalid UTF-8 was accepted.');
            } catch (TemplateException $Error) {
                self::assertSame('Invalid UTF-8 text.', $Error->getMessage());
            }
        }
    }
}
