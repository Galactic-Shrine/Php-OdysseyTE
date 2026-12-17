<?php declare(strict_types=1);

use GalacticShrine\Odyssey\Cache\FilesystemCompilationCache;
use GalacticShrine\Odyssey\Environment\Environment;
use GalacticShrine\Odyssey\Exception\TemplateException;
use GalacticShrine\Odyssey\Loader\ArrayLoader;
use GalacticShrine\Odyssey\Plugin\PluginManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

final class LocalizedFiltersTest extends TestCase {

    private const PROBE = '{{ amount | local_number }} | {{ date | local_datetime(zone) }}';

    #[RequiresPhpExtension('intl')]
    public function testFormattingMatchesTheApplicationContract(): void {

        $Date = new DateTimeImmutable('2026-12-06T07:30:00Z');
        foreach (['fr', 'en-US', 'de_DE', 'es', 'it', 'ja', 'ar', 'zh-Hant'] as $Locale) {
            $Engine = new Environment(new ArrayLoader(), Locale: $Locale);
            $Numbers = new NumberFormatter($Locale, NumberFormatter::DECIMAL);
            $Dates = new IntlDateFormatter($Locale, IntlDateFormatter::MEDIUM, IntlDateFormatter::SHORT, new DateTimeZone('Asia/Tokyo'));

            foreach ([0, 23.5, -12345.6789, 9007199254740993] as $Amount) {
                self::assertSame($Numbers->format($Amount) . ' | ' . $Dates->format($Date),
                    $Engine->RenderString(self::PROBE, ['amount' => $Amount, 'date' => $Date, 'zone' => 'Asia/Tokyo']));
            }
        }
        $Engine = new Environment(new ArrayLoader(), Locale: 'ja');
        self::assertStringContainsString('16:30', $Engine->RenderString('{{ date | LOCAL_DATE_TIME("Asia/Tokyo") }}', ['date' => $Date]));
    }

    #[RequiresPhpExtension('intl')]
    public function testDefaultTimezoneAndExplicitOverrideDoNotMutateTheInput(): void {

        $Date = new DateTime('2026-03-29T01:30:00Z');
        $Date->setTimezone(new DateTimeZone('America/New_York'));
        $Before = clone $Date;
        $Engine = new Environment(new ArrayLoader(), Locale: 'fr-FR', Timezone: 'Europe/Paris');
        $Result = $Engine->RenderString('{{ date|LocalDatetime }} / {{ date|local_datetime("UTC") }}', ['date' => $Date]);
        self::assertStringContainsString('03:30', $Result);
        self::assertStringEndsWith('01:30', $Result);
        self::assertEquals($Before, $Date);
        $Default = new Environment(new ArrayLoader(), Locale: 'fr');
        self::assertStringEndsWith('01:30', $Default->RenderString('{{ date|local_datetime }}', ['date' => $Date]));
    }

    #[RequiresPhpExtension('intl')]
    public function testLocaleAndTimezoneRemainDynamicWithSharedCompilationCache(): void {

        $Directory = sys_get_temp_dir() . '/odyssey-local-' . bin2hex(random_bytes(12));
        $Cache = new FilesystemCompilationCache($Directory);
        $Loader = new ArrayLoader(['main' => '{% include "partial" %}', 'partial' => '{{ n|Lo_calNumber }} {{ d|local_datetime }}']);
        $Request = (object) ['Locale' => 'fr', 'Zone' => 'Europe/Paris'];
        $Context = ['n' => 23.5, 'd' => new DateTimeImmutable('2026-12-06T07:30:00Z'), 'locale' => 'en'];

        try {
            $Engine = new Environment($Loader, CompilationCache: $Cache,
                Locale: fn () => $Request->Locale, Timezone: fn () => $Request->Zone);
            $French = $Engine->Render('main', $Context);
            self::assertStringStartsWith('23,5 ', $French);
            self::assertStringEndsWith('08:30', $French);
            $Request->Locale = 'ja';
            $Request->Zone = 'Asia/Tokyo';
            $Japanese = $Engine->Render('main', $Context);
            self::assertStringStartsWith('23.5 ', $Japanese);
            self::assertStringEndsWith('16:30', $Japanese);
            $Request->Locale = 'fr';
            $Request->Zone = 'Europe/Paris';
            self::assertSame($French, $Engine->Render('main', $Context));

            $Legacy = new Environment($Loader, CompilationCache: $Cache);
            $Legacy->RegisterFilter('local_number', static fn (int|float $Number): string => '<host>');
            $Legacy->RegisterFilter('local_datetime', static fn (DateTimeInterface $Date, string $Zone = 'UTC'): string => $Zone);
            self::assertSame('&lt;host&gt; UTC', $Legacy->Render('main', $Context));
            self::assertCount(2, glob($Directory . '/*.json'));
        } finally {
            $Cache->Clear();
            rmdir($Directory);
        }
    }

    public function testHostKeepsBothNamesWhenNativeFormattingIsNotRequested(): void {

        $Engine = new Environment(new ArrayLoader());
        $Engine->RegisterFilter('local_number', static fn (int|float $Number): string => 'app:' . $Number);
        $Engine->RegisterFilter('local_datetime', static fn (DateTimeInterface $Date, string $Timezone = 'UTC'): string => $Timezone);
        $Context = ['amount' => 23.5, 'date' => new DateTimeImmutable('@0'), 'zone' => 'Asia/Tokyo'];
        self::assertSame('app:23.5 | Asia/Tokyo', $Engine->RenderString(self::PROBE, $Context));
        self::assertSame('UTC', $Engine->RenderString('{{ date|local_datetime }}', $Context));
        self::assertSame('A_B', $Engine->RenderString('{{ "a_b"|upper }}'));
        $this->expectException(InvalidArgumentException::class);
        $Engine->RegisterFilter('LocalNumber', static fn () => 'duplicate');
    }

    public function testNativeNamesAreReservedAtomicallyAgainstAliasesAndPlugins(): void {

        $Engine = new Environment(new ArrayLoader(), Locale: 'fr');
        $Callback = static fn () => 'replacement';
        foreach ([
            fn () => $Engine->RegisterFilter('Local_Number', $Callback),
            fn () => $Engine->RegisterFilter('available', $Callback, ['free', 'LOCALDATETIME']),
            fn () => $Engine->Plugins()->Register('test', ['plugin' => $Callback], true, ['plugin' => ['localNumber']]),
        ] as $Register) {
            try {
                $Register();
                self::fail('An existing filter was replaced.');
            } catch (InvalidArgumentException) {
                self::assertSame([], $Engine->Plugins()->Catalog());
            }
        }
        $Engine->RegisterFilter('available', $Callback, ['free']);
        self::assertSame('replacement 42', $Engine->RenderString('{{ 1|free }} {{ 42|local_number }}'));

        $Plugins = new PluginManager();
        $Plugins->Register('test', ['local_date_time' => $Callback], true);
        try {
            new Environment(new ArrayLoader(), Plugins: $Plugins, Locale: 'en');
            self::fail('An existing plugin was shadowed.');
        } catch (InvalidArgumentException) {
            $Legacy = new Environment(new ArrayLoader(), Plugins: $Plugins);
            self::assertSame('replacement', $Legacy->RenderString('{% plugins ["test"] %}{{ 1|local_datetime }}'));
        }
    }

    public function testNeutralFallbackStillUsesTheRequestedTimeZone(): void {

        foreach (['', 'zz-ZZ', '<invalid>', "en\0US"] as $Locale) {
            $Engine = new Environment(new ArrayLoader(), Locale: $Locale);
            self::assertSame('-1234.5 | 2026-12-06 16:30', $Engine->RenderString(self::PROBE, [
                'amount' => -1234.5, 'date' => new DateTimeImmutable('2026-12-06T07:30:00Z'), 'zone' => 'Asia/Tokyo',
            ]));
        }
    }

    public function testFormattingReturnsEscapedTextAndRejectsAnInvalidTimezone(): void {

        $Engine = new Environment(new ArrayLoader(), Locale: 'en');
        $Engine->RegisterFilter('wrap', static fn (string $Text): string => '<x>' . $Text . '</x>');
        self::assertSame('<p title="&lt;x&gt;12&lt;/x&gt;"></p>', $Engine->RenderString('<p title="{{ 12|local_number|wrap }}"></p>'));
        try {
            $Engine->RenderString('{{ date|local_datetime(zone) }}', ['date' => new DateTimeImmutable('@0'), 'zone' => '<private>']);
            self::fail('An invalid time zone should be rejected.');
        } catch (TemplateException $Error) {
            self::assertSame('Invalid time zone.', $Error->getMessage());
        }
    }

    public function testUntrustedStringsAreNotParsedAsDatesOrNumbers(): void {

        $Engine = new Environment(new ArrayLoader(), Locale: 'fr');
        foreach (['local_number', 'local_datetime'] as $Name) {
            try {
                $Engine->RenderString('{{ value|' . $Name . ' }}', ['value' => '<script>private</script>']);
                self::fail('An invalid value was accepted.');
            } catch (TypeError $Error) {
                self::assertStringNotContainsString('private', $Error->getMessage());
            }
        }
    }
}
