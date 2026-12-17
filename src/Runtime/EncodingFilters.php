<?php declare(strict_types=1);

namespace GalacticShrine\Odyssey\Runtime;

use GalacticShrine\Odyssey\Exception\TemplateException;

/**
 * [EN] Encode data as ordinary strings. The renderer still escapes the result for HTML.
 * [FR] Encode les données en texte ordinaire. Le rendu conserve l’échappement HTML.
 *
 * @internal
 */
final readonly class EncodingFilters {

    public function __construct(private int $MaxItems) {}

    public static function UrlEncode(mixed $Value): string {

        if ($Value !== null && !is_scalar($Value) && !$Value instanceof Markup) {
            throw new TemplateException('Expected a scalar URL component.');
        }

        return rawurlencode((string) $Value);
    }

    /**
     * [EN] Accept only data trees. Never invoke a serializer or export public object properties.
     * [FR] Accepte uniquement des données simples, sans appeler de sérialiseur ni exporter les propriétés des objets.
     */
    public function JsonEncode(mixed $Value): string {

        $Remaining = $this->MaxItems;
        self::CheckData($Value, $Remaining, 0);
        try {
            return json_encode($Value, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT
                | JSON_HEX_APOS | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION, 64);
        } catch (\JsonException) {
            throw new TemplateException('Cannot encode this value as JSON.');
        }
    }

    private static function CheckData(mixed $Value, int &$Remaining, int $Depth): void {

        if ($Value === null || is_scalar($Value)) {
            return;
        }
        if (!is_array($Value)) {
            throw new TemplateException('JSON expects scalars, arrays or null.');
        }
        if ($Depth >= 64 || count($Value) > $Remaining) {
            throw new TemplateException('JSON traversal limit exceeded.');
        }

        $Remaining -= count($Value);
        foreach ($Value as $Item) {
            self::CheckData($Item, $Remaining, $Depth + 1);
        }
    }
}
