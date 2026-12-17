<?php declare(strict_types=1);

use GalacticShrine\Odyssey\Environment\Environment;
use GalacticShrine\Odyssey\Exception\TemplateException;
use GalacticShrine\Odyssey\Loader\ArrayLoader;
use GalacticShrine\Odyssey\Plugin\PluginManager;
use GalacticShrine\Odyssey\Plugin\PluginManifest;
use PHPUnit\Framework\TestCase;

final class FilterResolutionTest extends TestCase {

    public function testNativeAliasesAndUserAliasesOnlyNormalizeFilterNames(): void {

        $Env = new Environment(new ArrayLoader());
        $Env->RegisterFilter('CustomEncode', static fn (string $Value): string => rawurlencode($Value), ['Encoder_Texte', 'Percent']);
        self::assertSame('A_B a_b 3 A_B &lt;b&gt;', $Env->RenderString(
            '{{ Text_A|MAJ_USCULE }} {{ Text_A|Minuscule }} {{ Text_A|Longueur }} '
            . '{{ ""|ParDefaut("A_B") }} {{ "<b>"|Echapper }}', ['Text_A' => 'A_b']));
        self::assertSame('A_B a_b 3 A_B &lt;b&gt;', $Env->RenderString(
            '{{ Text_A|Upper }} {{ Text_A|Lo_Wer }} {{ Text_A|LENGTH }} '
            . '{{ null|Default("A_B") }} {{ "<b>"|Escape }}', ['Text_A' => 'A_b']));
        foreach (['custom_encode', 'CUSTOMENCODE', 'CustomEncode', 'EncoderTexte', 'pEr_Cent'] as $Filter) {
            self::assertSame('A_b%20C', $Env->RenderString('{{ "A_b C"|' . $Filter . ' }}'));
        }
        $this->expectException(TemplateException::class);
        $Env->RenderString('{{ texta|Upper }}', ['Text_A' => 'private']);
    }

    public function testHostAndPluginRegistrationIsAtomicInEitherOrder(): void {

        $Manager = new PluginManager();
        try {
            $Manager->Register('first', ['some_filter' => static fn ($V) => $V], true, ['some_filter' => ['PARDEFAUT']]);
            self::fail('Native aliases must be protected even before attaching an environment.');
        } catch (InvalidArgumentException) {
            self::assertSame([], $Manager->Catalog());
        }
        $Env = new Environment(new ArrayLoader(), Plugins: $Manager);
        $Another = new Environment(new ArrayLoader(), Plugins: $Manager);
        $Echo = static fn ($V) => $V;
        $Env->RegisterFilter('SharedName', $Echo, ['original']);
        $Another->RegisterFilter('SharedName', static fn ($V) => 'other');
        $Manager->Register('first', ['some_filter' => $Echo], true, ['some_filter' => ['alias_fr']]);
        $Catalog = $Manager->Catalog();
        foreach ([
            fn () => $Env->RegisterFilter('free', $Echo, ['spare', 'UP_PER']),
            fn () => $Env->RegisterFilter('free', $Echo, ['spare', 'ALIASFR']),
            fn () => $Env->RegisterFilter('free', $Echo, ['bad-name']),
            fn () => $Manager->Register('second', ['new' => $Echo, 'n_ew' => $Echo]),
            fn () => $Manager->Register('second', ['new' => $Echo], true, ['new' => ['spare', 'Shared_Name']]),
            fn () => $Manager->Register('second', ['new' => $Echo], false, ['new' => ['someFilter']]),
            fn () => $Manager->Register('second', ['new' => $Echo], false, ['typo' => ['spare']]),
            fn () => $Manager->DeclareRemoved('second', ['new', 'ParDefaut']),
        ] as $Invalid) {
            try {
                $Invalid();
                self::fail('An invalid registration was accepted.');
            } catch (InvalidArgumentException) {
                self::assertSame($Catalog, $Manager->Catalog());
            }
        }
        $Env->RegisterFilter('free', $Echo, ['spare']);
        $Manager->Register('second', ['new' => $Echo]);
        self::assertSame('ok', $Env->RenderString('{{ "ok"|SHARED_NAME|original|spare|free }}'));
        self::assertSame('other', $Another->RenderString('{{ "ok"|sharedname }}'));
        self::assertSame($Echo, $Manager->SelectedFilters(['first'])['alias_fr']);
        $Scoped = $Manager->TemplateFilters(['first']);
        self::assertSame($Scoped['somefilter'], $Scoped['aliasfr']);
        self::assertSame(['some_filter'], $Catalog[0]['filters']);
    }

    public function testScopedPluginAliasAndFailedActivationDoNotLeak(): void {

        $Manager = new PluginManager();
        $Callback = static fn ($V) => '[' . $V . ']';
        try {
            $Manager->RegisterManifest(new PluginManifest('bad', '1.0.0', Dependencies: ['missing' => '^1.0']),
                ['FeatureName' => $Callback], true, ['FeatureName' => ['en_fr']]);
            self::fail('Expected dependency failure.');
        } catch (TemplateException) {
            self::assertSame([], $Manager->Catalog());
        }
        $Manager->RegisterManifest(new PluginManifest('test_plugin', '1.0.0'),
            ['FeatureName' => $Callback], true, ['FeatureName' => ['en_fr']]);
        $Env = new Environment(new ArrayLoader([
            'page' => '{% plugins ["test_plugin"] %}{% include "child" %}{% component "card" %}',
            'child' => '{{ "a"|FEATURE_name }}',
            'card' => '{{ "b"|EnFr }}',
            'wrong' => '{% plugins ["testplugin"] %}{{ "b"|EnFr }}',
        ]), Plugins: $Manager);
        self::assertSame('[a][b]', $Env->Render('page'));
        foreach (['child', 'card', 'wrong'] as $Template) {
            try {
                $Env->Render($Template);
                self::fail('An unscoped filter was resolved.');
            } catch (TemplateException $Error) {
                self::assertStringContainsString('Unavailable filter', $Error->getMessage());
                self::assertStringNotContainsString('Did you mean', $Error->getMessage());
            }
        }
    }
}
