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
        $Disabled = $Env->Render('page', ['title' => 'A']);
        self::assertStringContainsString('Cette fonctionnalité est désactivée.', $Disabled);
        self::assertStringNotContainsString('[A]', $Disabled);
        $Env->Plugins()->Enable('badge');
        self::assertSame('[A]', $Env->Render('page', ['title' => 'A']));
        $Env->Plugins()->Disable('badge');
        self::assertSame($Disabled, $Env->Render('page', ['title' => 'A']));
        $this->expectException(TemplateException::class);
        $Env->Render('unscoped', ['title' => 'A']);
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

    public function testInheritanceSupportsMultipleLevelsAndParentContent(): void
    {
        $Loader = new ArrayLoader([
            'base' => '<h1>{% block title %}Base{% endblock %}</h1><main>{% block body %}original{% endblock %}</main>',
            'middle' => '{% extends "base" %}{% block title %}Middle({{ parent() }}){% endblock %}',
            'child' => '{% extends "middle" %}{% block title %}Child({{ parent() }}){% endblock %}'
                . '{% block body %}Hello {{ name }}{% endblock %}',
        ]);
        self::assertSame('<h1>Child(Middle(Base))</h1><main>Hello &lt;test&gt;</main>',
            (new Environment($Loader))->Render('child', ['name' => '<test>']));
    }

    public function testInheritanceRejectsCyclesAndOutputOutsideBlocks(): void
    {
        $Loader = new ArrayLoader([
            'a' => '{% extends "b" %}{% block content %}A{% endblock %}',
            'b' => '{% extends "a" %}{% block content %}B{% endblock %}',
        ]);
        try {
            (new Environment($Loader))->Render('a');
            self::fail('Expected cycle rejection.');
        } catch (TemplateException $Error) {
            self::assertStringContainsString('Cyclic', $Error->getMessage());
        }
        $this->expectException(SyntaxException::class);
        (new Environment(new ArrayLoader()))->RenderString('{% extends "a" %}unexpected output');
    }

    public function testOnlyParentBlockMayInvokeParentFunction(): void
    {
        $this->expectException(SyntaxException::class);
        (new Environment(new ArrayLoader()))->RenderString('{{ parent() }}');
    }

    public function testComponentsReceiveIsolatedProps(): void
    {
        $Loader = new ArrayLoader([
            'card' => '<article>{{ title }}</article>',
            'page' => '{% component "card" with props %}',
            'private' => '{{ secret }}',
            'leak' => '{% component "private" %}',
        ]);
        $Env = new Environment($Loader);
        self::assertSame('<article>&lt;b&gt;</article>', $Env->Render('page', ['props' => ['title' => '<b>']]));
        $this->expectException(TemplateException::class);
        $Env->Render('leak', ['secret' => 'private']);
    }

    public function testPersistentJsonCacheInvalidatesAfterSourceChange(): void
    {
        $CacheDir = sys_get_temp_dir() . '/odyssey-cache-' . bin2hex(random_bytes(6));
        $Cache = new \GalacticShrine\Odyssey\Cache\FilesystemCompilationCache($CacheDir);
        $Loader = new ArrayLoader(['a' => 'Hi {{ name }}']);
        try {
            $First = new Environment($Loader, CompilationCache: $Cache);
            self::assertSame('Hi Ada', $First->Render('a', ['name' => 'Ada']));
            self::assertNotEmpty(glob($CacheDir . '/*.json'));
            $Second = new Environment($Loader, CompilationCache: $Cache);
            self::assertSame('Hi Max', $Second->Render('a', ['name' => 'Max']));
            $Loader->Set('a', 'Hello {{ name }}');
            self::assertSame('Hello Ada', $Second->Render('a', ['name' => 'Ada']));
            $Second->ClearPersistentCache();
            self::assertSame([], glob($CacheDir . '/*.json') ?: []);
        } finally {
            $Cache->Clear();
            @rmdir($CacheDir);
        }
    }

    public function testIncludeAndComponentsShareIterationBudget(): void
    {
        $Loader = new ArrayLoader([
            'outer' => '{% for row in rows %}{% include "inner" %}{% endfor %}',
            'inner' => '{% for item in items %}x{% endfor %}',
        ]);
        $this->expectException(TemplateException::class);
        (new Environment($Loader, MaxLoopIterations: 3))->Render('outer', [
            'rows' => [1, 2], 'items' => [1, 2],
        ]);
    }
}
