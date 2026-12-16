<?php

declare(strict_types=1);

use GalacticShrine\Odyssey\Exception\TemplateException;
use GalacticShrine\Odyssey\Loader\ArrayLoader;
use GalacticShrine\Odyssey\Environment\Environment;
use GalacticShrine\Odyssey\Plugin\PluginManager;
use GalacticShrine\Odyssey\Plugin\PluginManifest;
use GalacticShrine\Odyssey\Plugin\VersionConstraint;
use PHPUnit\Framework\TestCase;

final class PluginLifecycleTest extends TestCase
{
    public function testVersionRangesAndPlatformCompatibility(): void
    {
        self::assertTrue(VersionConstraint::Satisfies('8.4.24', '^8.4'));
        self::assertFalse(VersionConstraint::Satisfies('8.5.0', '~8.4'));
        self::assertTrue(VersionConstraint::Satisfies('1.2.9', '>=1.2,<2.0'));
        self::assertFalse(VersionConstraint::Satisfies('0.2.0', '^0.1'));
        self::assertTrue(VersionConstraint::Satisfies('0.1.0', '^0.1'));
        $Manifest = PluginManifest::FromJson('{"name":"seo","version":"1.0.0","requires":{"php":"^8.4","odyssey":"^0.1"}}');
        self::assertTrue($Manifest->IsCompatible('8.4.24'));
        self::assertFalse($Manifest->IsCompatible('8.3.5'));
        $this->expectException(\InvalidArgumentException::class);
        PluginManifest::FromJson('{"name":"seo","version":"1.0.0","php_code":"system()"}');
    }

    public function testDependencyActivationAndCascadeAreTransactional(): void
    {
        $Manager = new PluginManager();
        $Manager->RegisterManifest(new PluginManifest('base', '1.2.0'), ['base_filter' => static fn ($V) => (string)$V]);
        $Manager->RegisterManifest(new PluginManifest('layout', '1.0.0', Dependencies: ['base' => '^1.2']));
        $Manager->RegisterManifest(new PluginManifest('child', '1.0.0', Dependencies: ['layout' => '^1.0']));
        $Manager->Enable('child');
        self::assertTrue($Manager->IsEnabled('base'));
        self::assertTrue($Manager->IsEnabled('layout'));
        self::assertTrue($Manager->IsEnabled('child'));
        try {
            $Manager->Disable('base');
            self::fail('Must not disable an enabled dependency.');
        } catch (TemplateException) { self::assertTrue($Manager->IsEnabled('base')); }
        $Manager->Disable('base', Cascade: true);
        self::assertFalse($Manager->IsEnabled('base'));
        self::assertFalse($Manager->IsEnabled('layout'));
        self::assertFalse($Manager->IsEnabled('child'));
    }

    public function testMissingDependencyCannotPartiallyEnablePlugins(): void
    {
        $Manager = new PluginManager();
        $Manager->RegisterManifest(new PluginManifest('good', '1.0.0'));
        $Manager->RegisterManifest(new PluginManifest('broken', '1.0.0', Dependencies: ['missing' => '^1.0']));
        try {
            $Manager->EnableMany(['good', 'broken']);
            self::fail('EnableMany should be atomic.');
        } catch (TemplateException) {
            self::assertFalse($Manager->IsEnabled('good'));
            self::assertFalse($Manager->IsEnabled('broken'));
        }
    }

    public function testPluginSettingsAreStrictlyValidatedAndExported(): void
    {
        $Manager = new PluginManager();
        $Manager->RegisterManifest(new PluginManifest('theme', '1.3.0', SettingsSchema: [
            'label' => ['type' => 'string', 'default' => 'Hello'],
            'enabled' => ['type' => 'boolean', 'default' => false],
            'count' => ['type' => 'integer', 'default' => 2],
        ]));
        self::assertSame(['label' => 'Hello', 'enabled' => false, 'count' => 2], $Manager->Settings('theme'));
        $Manager->Configure('theme', ['label' => '<script>', 'enabled' => true, 'count' => 5]);
        $Manager->Enable('theme');
        $Another = new PluginManager();
        $Another->RegisterManifest($Manager->Manifest('theme'));
        $Another->ImportStates($Manager->ExportStates());
        self::assertSame($Manager->ExportStates(), $Another->ExportStates());
        $this->expectException(\InvalidArgumentException::class);
        $Manager->Configure('theme', ['count' => '5']);
    }

    public function testReadOnlyReleaseInspectionChecksPlatformAndInstalledDependencies(): void
    {
        $Manager = new PluginManager('8.4.24');
        $Manager->RegisterManifest(new PluginManifest('seo', '1.0.0'));
        $Manager->RegisterManifest(new PluginManifest('base', '1.0.0'));
        $Manager->RegisterManifest(new PluginManifest('dependent', '1.0.0', Dependencies: ['seo' => '^1.0']));
        $Inspector = new \GalacticShrine\Odyssey\Plugin\PluginUpdateInspector($Manager, '8.4.24');
        $Results = $Inspector->Check([
            new PluginManifest('seo', '1.1.0', Dependencies: ['base' => '^1.0']),
            new PluginManifest('seo', '2.0.0', PhpConstraint: '^9.0'),
            new PluginManifest('seo', '2.1.0', Dependencies: ['base' => '^2.0']),
            new PluginManifest('seo', '2.2.0'),
        ]);
        self::assertCount(4, $Results);
        self::assertTrue($Results[0]['compatible']);
        self::assertFalse($Results[1]['compatible']);
        self::assertFalse($Results[2]['compatible']);
        self::assertSame('dependency_version_incompatible', $Results[2]['reason']);
        self::assertSame('dependent_version_incompatible', $Results[3]['reason']);
        self::assertSame('1.0.0', $Manager->Manifest('seo')->Version);
    }

    public function testIncompatiblePluginIsRejectedWithoutRegistration(): void
    {
        $Manager = new PluginManager('8.4.24');
        $this->expectException(TemplateException::class);
        $Manager->RegisterManifest(new PluginManifest('future', '1.0.0', PhpConstraint: '^9.0'));
    }

    public function testTemplatePluginFiltersAreDisabledImmediatelyWhenPluginIsTurnedOff(): void
    {
        $Environment = new Environment(new ArrayLoader(['page' => '{% plugins ["badge"] %}{{ name | badge }}']));
        $Environment->Plugins()->RegisterManifest(new PluginManifest('badge', '1.0.0'), [
            'badge' => static fn ($Value): string => '***' . $Value . '***',
        ]);
        $Environment->Plugins()->Enable('badge');
        self::assertSame('***Ada***', $Environment->Render('page', ['name' => 'Ada']));
        $Environment->Plugins()->Disable('badge');
        self::assertSame([], $Environment->Plugins()->SelectedFilters(['badge']));
        $Notice = $Environment->Render('page', ['name' => 'Ada']);
        self::assertStringContainsString('Cette fonctionnalité est désactivée.', $Notice);
        self::assertStringNotContainsString('Ada', $Notice);
    }
}
