<?php declare(strict_types=1);

use GalacticShrine\Odyssey\Environment\Environment;
use GalacticShrine\Odyssey\Exception\TemplateException;
use GalacticShrine\Odyssey\Loader\ArrayLoader;
use GalacticShrine\Odyssey\Plugin\PluginManager;
use GalacticShrine\Odyssey\Runtime\Markup;
use PHPUnit\Framework\TestCase;

final class CollectionFiltersTest extends TestCase {

    private Environment $Engine;

    protected function setUp(): void {

        $this->Engine = new Environment(new ArrayLoader());
    }

    public function testListsAndMapsFollowValueOrderWithoutMovingTheArrayCursor(): void {

        $Template = '{{ items|first }}:{{ items|last }}:{{ items|join(", ") }}:{{ items|join }}';
        foreach ([
            ['z', 'a', 'b'],
            ['last' => 'z', 40 => 'a', -1 => 'b'],
            [12 => 'z', 0 => 'a', '' => 'b'],
        ] as $Items) {
            next($Items);
            self::assertSame('z:b:z, a, b:zab', $this->Engine->RenderString($Template, ['items' => $Items]));
            self::assertSame('a', current($Items));
        }
        self::assertSame('0:0:0:0', $this->Engine->RenderString($Template, ['items' => [0]]));
    }

    public function testEmptyInputsAndSelectedTypesRemainDistinct(): void {

        $this->Engine->RegisterFilter('kind', static fn (mixed $Value): string => get_debug_type($Value));
        $Template = '{{ items|first|kind }}:{{ items|last|kind }}:{{ items|join("/") }}';
        foreach ([[], null, new ArrayIterator([])] as $Items) {
            self::assertSame('null:null:', $this->Engine->RenderString($Template, ['items' => $Items]));
        }
        self::assertSame('int:bool:0/1/1.5///', $this->Engine->RenderString(
            $Template, ['items' => [0, true, 1.5, null, '', false]]));
        self::assertSame('0|empty', $this->Engine->RenderString(
            '{{ v|first|default("empty") }}|{{ v|last|par_defaut("empty") }}', ['v' => [0, null]]));
        self::assertSame('array:stdClass', $this->Engine->RenderString(
            '{{ v|first|kind }}:{{ v|last|kind }}', ['v' => [['a'], new stdClass()]]));
        self::assertSame('null:null', $this->Engine->RenderString('{{ ""|first|kind }}:{{ ""|last|kind }}'));
    }

    public function testIteratorsAreReadOnceAndRepeatedKeysAreNotCollapsed(): void {

        $Short = static function (): Generator {
            yield 'one';
            self::fail('First read past the first item.');
        };
        $Sequence = static function (): Generator {
            yield 'same' => '你好';
            yield 'same' => 'سلام';
            yield 'same' => 'é';
        };
        self::assertSame('one', $this->Engine->RenderString('{{ v|first }}', ['v' => $Short()]));
        self::assertSame('é', $this->Engine->RenderString('{{ v|last }}', ['v' => $Sequence()]));
        self::assertSame('你好🌱سلام🌱é', $this->Engine->RenderString('{{ v|join("🌱") }}', ['v' => $Sequence()]));
    }

    public function testTraversalsRespectTheConfiguredLimitAndDoNotLeakBetweenCalls(): void {

        $Engine = new Environment(new ArrayLoader(), MaxLoopIterations: 2);
        foreach (['last', 'join'] as $Filter) {
            try {
                $Engine->RenderString('{{ v|' . $Filter . ' }}', ['v' => new ArrayIterator([1, 2, 3])]);
                self::fail('A traversal exceeded the limit.');
            } catch (TemplateException $Error) {
                self::assertSame('Template iteration limit exceeded.', $Error->getMessage());
            }
        }
        self::assertSame('2/12', $Engine->RenderString('{{ v|last }}/{{ v|join }}', ['v' => new ArrayIterator([1, 2])]));
        self::assertSame('3', $Engine->RenderString('{{ v|last }}', ['v' => [1, 2, 3]]));
        $this->expectException(TemplateException::class);
        $Engine->RenderString('{{ v|join }}', ['v' => [1, 2, 3]]);
    }

    public function testTextSelectionKeepsExtendedGraphemesIntact(): void {

        $Template = '{{ v|first }}|{{ v|last }}';
        foreach (["e\u{301}", '👨‍👨‍👧‍👦', '👩🏿‍🚀', '🇫🇷', '1️⃣', '界', '0', "\r\n"] as $Cluster) {
            self::assertSame($Cluster . '|' . $Cluster, $this->Engine->RenderString(
                $Template, ['v' => $Cluster . 'abc' . $Cluster]));
        }
        self::assertSame('🇫🇷|🇯', $this->Engine->RenderString($Template, ['v' => '🇫🇷🇯']));
        self::assertSame('🐈|🐈', $this->Engine->RenderString($Template, ['v' => '🐈']));
    }

    public function testAliasesComposeAndKeepLoopFirstAndContextFieldsIntact(): void {

        $Engine = new Environment(new ArrayLoader([
            'list' => '{% for row in rows %}{% if loop.first %}{{ row.first }}{% endif %}'
                . '{{ row.values|PRE_MIER|upper }}{{ row.values|der_Nier|lower }}'
                . '{{ row.values|Jo_indre("-")|replace("-", "/") }}{% endfor %}',
        ]));
        foreach (['a', 'c'] as $Letter) {
            self::assertSame('!' . strtoupper($Letter) . 'b' . $Letter . '/BXxX', $Engine->Render('list', [
                'rows' => [['first' => '!', 'values' => [$Letter, 'B']], ['first' => '?', 'values' => ['X']]],
            ]));
        }
        self::assertSame('a+b', $this->Engine->RenderString('{{ rows|F_IRST|L_AST|J_OIN("+") }}', [
            'rows' => [[['unused'], ['a', 'b']]],
        ]));
    }

    public function testSelectedAndJoinedTextIsEscapedAtOutputIncludingTheSeparator(): void {

        $Items = [new Markup('<b>'), new class implements Stringable {
            public function __toString(): string {

                return '"&';
            }
        }, '<img>'];
        self::assertSame('&lt;b&gt;|&lt;img&gt;', $this->Engine->RenderString(
            '{{ items|first }}|{{ items|last }}', ['items' => $Items]));
        self::assertSame('<p title="&lt;b&gt;&quot;&gt;&lt;i&gt;&quot;&amp;&quot;&gt;&lt;i&gt;&lt;img&gt;">',
            $this->Engine->RenderString('<p title="{{ items|join(separator) }}">', ['items' => $Items, 'separator' => '"><i>']));
        self::assertSame('&lt;|&gt;', $this->Engine->RenderString(
            '{{ text|premier }}|{{ text|dernier }}', ['text' => new Markup('<x>')]));
    }

    public function testInvalidTypesAndEncodingFailWithoutLeakingValues(): void {

        foreach ([
            ['first', 42], ['last', false], ['first', new stdClass()], ['join', 'private'],
            ['join', [['private']]], ['join', [new stdClass()]], ['join(false)', ['private']],
            ['first', "private\xFF"], ['last', "private\xFF"], ['join', ["private\xFF"]],
            ['join(separator)', ['a', 'b']],
        ] as [$Filter, $Value]) {
            try {
                $this->Engine->RenderString('{{ value|' . $Filter . ' }}', ['value' => $Value, 'separator' => "private\xFF"]);
                self::fail('Invalid input accepted for ' . $Filter);
            } catch (TemplateException $Error) {
                self::assertStringNotContainsString('private', $Error->getMessage());
            }
        }
    }

    public function testNativeNamesAndAliasesRejectApplicationAndPluginCollisionsAtomically(): void {

        $Callback = static fn () => 'ok';
        foreach (['F_irst', 'Pre_Mier', 'LA_ST', 'dernier', 'JOIN', 'j_oindre'] as $Name) {
            $Plugins = new PluginManager();
            try {
                $Plugins->Register('test', ['free' => $Callback], true, ['free' => ['unused', $Name]]);
                self::fail('Plugin alias claimed a native name.');
            } catch (InvalidArgumentException) {
                self::assertSame([], $Plugins->Catalog());
            }
            $Engine = new Environment(new ArrayLoader(), Plugins: $Plugins);
            try {
                $Engine->RegisterFilter('free', $Callback, ['unused', $Name]);
                self::fail('Application alias claimed a native name.');
            } catch (InvalidArgumentException) {
                $Engine->RegisterFilter('free', $Callback, ['unused']);
                self::assertSame('ok:a:b:ab', $Engine->RenderString(
                    '{{ v|unused }}:{{ v|premier }}:{{ v|dernier }}:{{ v|joindre }}', ['v' => ['a', 'b']]));
            }
        }
    }
}
