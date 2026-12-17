<?php declare(strict_types=1);

namespace GalacticShrine\Odyssey\Runtime;

use GalacticShrine\Odyssey\Exception\TemplateException;

/**
 * [EN] Plain text for the current host locale. No process-wide locale or time zone is changed.
 * [FR] Texte brut dans la locale de l’application. La locale et le fuseau du processus restent inchangés.
 *
 * @internal
 */
final readonly class LocalizedFilters {

    public function __construct(
        private string|\Closure $Locale,
        private string|\Closure $Timezone,
    ) {}

    public function Number(int|float $Number): string {

        $Locale = $this->CurrentLocale();
        if ($Locale !== null) {
            try {
                $Formatter = new \NumberFormatter($Locale, \NumberFormatter::DECIMAL);
                $Text = $Formatter->format($Number);
                if ($Text !== false) {
                    return $Text;
                }
            } catch (\IntlException|\ValueError) {
                // [EN] ICU cannot format this locale. Use the same fallback as without intl.
                // [FR] ICU ne peut pas traiter cette locale. Utiliser le même repli que sans intl.
            }
        }

        return (string) $Number;
    }

    public function DateTime(\DateTimeInterface $Date, ?string $Timezone = null): string {

        $Timezone ??= $this->Timezone instanceof \Closure ? ($this->Timezone)() : $this->Timezone;
        try {
            $Zone = new \DateTimeZone($Timezone);
        } catch (\DateInvalidTimeZoneException|\ValueError $Error) {
            throw new TemplateException('Invalid time zone.', previous: $Error);
        }

        $Locale = $this->CurrentLocale();
        if ($Locale !== null) {
            try {
                $Formatter = new \IntlDateFormatter($Locale, \IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT, $Zone);
                $Text = $Formatter->format($Date);
                if ($Text !== false) {
                    return $Text;
                }
            } catch (\IntlException|\ValueError) {
                // [EN] Keep the requested time zone even when formatting without ICU.
                // [FR] Conserver le fuseau demandé même en l’absence de formatage ICU.
            }
        }

        return \DateTimeImmutable::createFromInterface($Date)->setTimezone($Zone)->format('Y-m-d H:i');
    }

    private function CurrentLocale(): ?string {

        if (!extension_loaded('intl')) {
            return null;
        }

        $Locale = $this->Locale instanceof \Closure ? ($this->Locale)() : $this->Locale;
        if (trim($Locale) === '' || str_contains($Locale, "\0")) {
            return null;
        }

        return $Locale;
    }
}
