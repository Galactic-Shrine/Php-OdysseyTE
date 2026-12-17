<?php declare(strict_types=1);

namespace GalacticShrine\Odyssey\Runtime;

use GalacticShrine\Odyssey\Exception\TemplateException;

/**
 * [EN] Select or join values in iteration order. Each traversal has its own limit.
 * [FR] Sélectionne ou assemble les valeurs dans leur ordre de parcours. Chaque parcours a sa propre limite.
 *
 * @internal
 */
final readonly class CollectionFilters {

    public function __construct(private int $MaxIterations) {}

    /**
     * [EN] Read only the first value or grapheme. Empty inputs yield null.
     * [FR] Lit uniquement la première valeur ou le premier graphème. Une entrée vide donne null.
     */
    public function First(mixed $Value): mixed {

        return $this->Edge($Value, false);
    }

    /**
     * [EN] Read the last value or grapheme. A single-pass iterator is consumed.
     * [FR] Lit la dernière valeur ou le dernier graphème. Un itérateur à passage unique est consommé.
     */
    public function Last(mixed $Value): mixed {

        return $this->Edge($Value, true);
    }

    /**
     * [EN] Join renderable values as plain text, including empty positions and the literal separator.
     * [FR] Assemble les valeurs affichables en texte brut en conservant les positions vides et le séparateur littéral.
     */
    public function Join(mixed $Value, mixed $Separator = ''): string {

        if (!is_string($Separator)) {
            throw new TemplateException('The join separator must be a string.');
        }
        self::CheckEncoding($Separator);
        $Result = '';
        $Between = '';
        foreach ($this->Items($Value) as $Item) {
            if ($Item !== null && !is_scalar($Item) && !$Item instanceof \Stringable) {
                throw new TemplateException('Cannot join a non-renderable value.');
            }
            $Text = (string) $Item;
            self::CheckEncoding($Text);
            $Result .= $Between . $Text;
            $Between = $Separator;
        }

        return $Result;
    }

    private function Edge(mixed $Value, bool $Last): mixed {

        if (is_array($Value)) {
            $Key = $Last ? array_key_last($Value) : array_key_first($Value);
            $Selected = $Key === null ? null : $Value[$Key];
        } elseif ($Value instanceof \Traversable) {
            $Selected = null;
            foreach ($this->Items($Value) as $Item) {
                $Selected = $Item;
                if (!$Last) {
                    break;
                }
            }
        } elseif (is_string($Value) || $Value instanceof \Stringable || $Value === null) {
            return self::Grapheme((string) $Value, $Last);
        } else {
            throw new TemplateException('Expected a collection or text.');
        }

        // [EN] Selection must not bypass escaping at a new output location.
        // [FR] La sélection doit conserver l’échappement au nouvel emplacement d’affichage.
        return $Selected instanceof Markup ? $Selected->Html : $Selected;
    }

    private function Items(mixed $Value): \Generator {

        if ($Value === null) {
            return;
        }
        if (!is_iterable($Value)) {
            throw new TemplateException('Expected an array or iterable.');
        }

        $Count = 0;
        foreach ($Value as $Item) {
            if (++$Count > $this->MaxIterations) {
                throw new TemplateException('Template iteration limit exceeded.');
            }
            yield $Item;
        }
    }

    private static function Grapheme(string $Text, bool $Last): ?string {

        if ($Text === '') {
            return null;
        }
        self::CheckEncoding($Text);
        if (function_exists('grapheme_substr')) {
            $Result = grapheme_substr($Text, $Last ? -1 : 0, 1);
            if ($Result === false) {
                throw new TemplateException('Unable to select a grapheme.');
            }

            return $Result;
        }

        // [EN] Walk forward to preserve grapheme boundaries even for runs of regional indicators.
        // [FR] Parcourt le texte depuis le début pour respecter les paires d’indicateurs régionaux.
        $Offset = 0;
        do {
            if (preg_match('/\G\X/u', $Text, $Match, 0, $Offset) !== 1) {
                throw new TemplateException('Unable to select a grapheme.');
            }
            $Offset += strlen($Match[0]);
        } while ($Last && $Offset < strlen($Text));

        return $Match[0];
    }

    private static function CheckEncoding(string $Text): void {

        if (preg_match('//u', $Text) !== 1) {
            throw new TemplateException('Invalid UTF-8 text.');
        }
    }
}
