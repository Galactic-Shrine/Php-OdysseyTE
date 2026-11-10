<?php
declare(strict_types=1);

use GalacticShrine\Odyssey\Environment\Environment;
use GalacticShrine\Odyssey\Loader\ArrayLoader;
use GalacticShrine\Odyssey\Loader\FilesystemLoader;
use GalacticShrine\Odyssey\Runtime\Markup;
use GalacticShrine\Odyssey\Exception\TemplateException;
use GalacticShrine\Odyssey\Exception\SyntaxException;
use GalacticShrine\Odyssey\Exception\SecurityException;
use PHPUnit\Framework\TestCase;

final class OdysseyEngineTest extends TestCase
{
    public function testVariablesAreHtmlEscapedByDefault(): void
    {
        $Env = new Environment(new ArrayLoader());
        self::assertSame('&lt;script&gt;&quot;&amp;', $Env->RenderString('{{ value }}', ['value' => '<script>"&']));
        self::assertSame('Hello Ada', $Env->RenderString('Hello {{ user.name }}', ['user' => ['name' => 'Ada']]));
    }

    public function testSafeMarkupNeedsExplicitTrustedValue(): void
    {
        $Env = new Environment(new ArrayLoader());
        self::assertSame('<strong>safe</strong>', $Env->RenderString('{{ html }}',
            ['html' => new Markup('<strong>safe</strong>')]));
    }

    public function testIfElseComparisonsAndBooleanOperators(): void
    {
        $Env = new Environment(new ArrayLoader());
        $Template = '{% if score >= 10 and not blocked %}PASS{% else %}FAIL{% endif %}';
        self::assertSame('PASS', $Env->RenderString($Template, ['score' => 12, 'blocked' => false]));
        self::assertSame('FAIL', $Env->RenderString($Template, ['score' => 1, 'blocked' => false]));
    }

    public function testForLoopsAndScopedVariables(): void
    {
        $Env = new Environment(new ArrayLoader());
        self::assertSame('1:a;2:b;', $Env->RenderString(
            '{% for item in items %}{{ loop.index }}:{{ item }};{% endfor %}',
            ['items' => ['a', 'b']]));
    }

    public function testIncludesAndCompilationCacheInvalidation(): void
    {
        $Loader = new ArrayLoader(['page' => '{% include "section" %}', 'section' => '<p>{{ name }}</p>']);
        $Env = new Environment($Loader);
        self::assertSame('<p>Ada</p>', $Env->Render('page', ['name' => 'Ada']));
        $Loader->Set('section', '<b>{{ name }}</b>');
        self::assertSame('<b>Ada</b>', $Env->Render('page', ['name' => 'Ada']));
    }

    public function testPluginFilterIsScopedAndEnabledDynamically(): void
    {
        $Env = new Environment(new ArrayLoader([
            'page' => '{% plugins ["badge"] %}{{ title | badge }}',
            'unscoped' => '{{ title | badge }}',
        ]));
        $Env->Plugins()->Register('badge', ['badge' => static fn ($v): string => '[' . $v . ']']);
        try {
            $Env->Render('page', ['title' => 'A']);
            self::fail('Disabled plugin filter was used.');
        } catch (TemplateException $Error) {
            self::assertStringContainsString('Unavailable filter', $Error->getMessage());
        }
        $Env->Plugins()->Enable('badge');
        self::assertSame('[A]', $Env->Render('page', ['title' => 'A']));
        $Env->Plugins()->Disable('badge');
        $this->expectException(TemplateException::class);
        $Env->Render('page', ['title' => 'A']);
    }

    public function testPluginRequirementsFlowToIncludedTemplatesOnly(): void
    {
        $Loader = new ArrayLoader([
            'parent' => '{% plugins ["badge"] %}{% include "child" %}',
            'child' => '{{ value | badge }}',
        ]);
        $Env = new Environment($Loader);
        $Env->Plugins()->Register('badge', ['badge' => static fn ($v): string => '<' . $v . '>'], true);
        self::assertSame('&lt;ok&gt;', $Env->Render('parent', ['value' => 'ok']));
        $this->expectException(TemplateException::class);
        $Env->Render('child', ['value' => 'ok']);
    }

    public function testBuiltInFiltersAndFilterArguments(): void
    {
        $Env = new Environment(new ArrayLoader());
        self::assertSame('GUEST 3', $Env->RenderString('{{ user | default("guest") | upper }} {{ items | length }}',
            ['user' => null, 'items' => [1,2,3]]));
    }

    public function testStrictMissingVariablesFailExplicitly(): void
    {
        $this->expectException(TemplateException::class);
        (new Environment(new ArrayLoader()))->RenderString('{{ unknown }}');
    }

    public function testArbitraryPhpFunctionCallsAreNotAllowed(): void
    {
        $this->expectException(SyntaxException::class);
        (new Environment(new ArrayLoader()))->RenderString('{{ system("whoami") }}');
    }

    public function testUnclosedStatementsCannotRenderSilently(): void
    {
        $this->expectException(SyntaxException::class);
        (new Environment(new ArrayLoader()))->RenderString('{% if ready %}hi');
    }

    public function testIncludeCycleIsRejected(): void
    {
        $this->expectException(TemplateException::class);
        (new Environment(new ArrayLoader(['a' => '{% include "b" %}', 'b' => '{% include "a" %}'])))->Render('a');
    }

    public function testIterationLimitIsEnforced(): void
    {
        $this->expectException(TemplateException::class);
        (new Environment(new ArrayLoader(), MaxLoopIterations: 2))->RenderString(
            '{% for item in items %}{{ item }}{% endfor %}', ['items' => [1,2,3]]);
    }

    public function testNestedLoopsShareOneIterationBudget(): void
    {
        $Env = new Environment(new ArrayLoader(), MaxLoopIterations: 3);
        $this->expectException(TemplateException::class);
        $Env->RenderString('{% for row in rows %}{% for item in items %}x{% endfor %}{% endfor %}',
            ['rows' => [1,2], 'items' => [1,2]]);
    }

    public function testCommentsAndSingleQuotedPluginDeclarations(): void
    {
        $Env = new Environment(new ArrayLoader());
        $Env->Plugins()->Register('badge', ['badge' => static fn ($v): string => '['.$v.']'], true);
        self::assertSame('[x]', $Env->RenderString('{# Ignored #}{% plugins [\'badge\'] %}{{ "x" | badge }}'));
    }

    public function testPluginRejectsUntrustedCallableStrings(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Environment(new ArrayLoader()))->Plugins()->Register('unsafe', ['danger' => 'system']);
    }

    public function testNonStrictModeAllowsMissingVariables(): void
    {
        self::assertSame('Guest', (new Environment(new ArrayLoader(), StrictVariables: false))
            ->RenderString('{{ missing | default("Guest") }}'));
    }

    public function testFilesystemLoaderRejectsTraversal(): void
    {
        $Folder = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ender-odyssey-' . bin2hex(random_bytes(5));
        mkdir($Folder, 0700);
        try {
            $Loader = new FilesystemLoader($Folder);
            $this->expectException(SecurityException::class);
            $Loader->GetSource('../secrets');
        } finally { rmdir($Folder); }
    }
}
