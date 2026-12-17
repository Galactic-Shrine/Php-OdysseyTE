<?php declare(strict_types=1);

namespace GalacticShrine\Odyssey\Runtime;

use GalacticShrine\Odyssey\Exception\TemplateException;

/**
 * [EN] Native text transformations always return plain text, including for trusted markup.
 * [FR] Les transformations natives renvoient du texte brut, même pour du balisage de confiance.
 *
 * @internal
 */
final class TextFilters {

    /**
     * [EN] Replace literal occurrences in one pass. An empty search leaves the input unchanged.
     * [FR] Remplace les occurrences littérales en une passe. Une recherche vide laisse le texte intact.
     */
    public static function Replace(string|\Stringable|null $Value, string $Search, string $Replacement): string {

        return str_replace(self::Text($Search), self::Text($Replacement), self::Text($Value));
    }

    /**
     * [EN] Lowercase the whole string, then titlecase its first character without trimming it.
     * [FR] Passe le texte en minuscules puis met son premier caractère en capitale sans supprimer les espaces.
     */
    public static function Capitalize(string|\Stringable|null $Value): string {

        $Text = self::Lowercase(self::Text($Value));
        if (function_exists('mb_ucfirst')) {
            return mb_ucfirst($Text, 'UTF-8');
        }
        if (class_exists(\IntlChar::class, false)) {
            return preg_replace_callback('/\A./us', static fn (array $Match): string => \IntlChar::totitle($Match[0]), $Text);
        }

        return ucfirst($Text);
    }

    /**
     * [EN] The limit counts extended grapheme clusters, including the suffix when the text is shortened.
     * [FR] La limite compte les graphèmes étendus, suffixe compris lorsque le texte est raccourci.
     */
    public static function Truncate(string|\Stringable|null $Value, int $Limit = 120, string $Suffix = '…'): string {

        if ($Limit < 0) {
            throw new TemplateException('The truncation limit cannot be negative.');
        }

        $Text = self::Text($Value);
        $Suffix = self::Text($Suffix);
        if ($Limit === 0) {
            return '';
        }
        if (strlen($Text) <= $Limit || self::Length($Text) <= $Limit) {
            return $Text;
        }

        $SuffixLength = self::Length($Suffix);
        if ($SuffixLength >= $Limit) {
            return self::Prefix($Suffix, $Limit);
        }

        return self::Prefix($Text, $Limit - $SuffixLength) . $Suffix;
    }

    /**
     * [EN] Join Unicode words with hyphens. ICU folds Latin accents and preserves other scripts.
     * [FR] Relie les mots Unicode par des tirets. ICU simplifie les lettres latines et conserve les autres écritures.
     */
    public static function Slug(string|\Stringable|null $Value): string {

        $Text = self::Text($Value);
        if (function_exists('transliterator_transliterate')) {
            $Latin = transliterator_transliterate('Latin-ASCII', $Text);
            if ($Latin !== false) {
                $Text = $Latin;
            }
        }

        if (preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}\p{M}]*/u', self::Lowercase($Text), $Words) === false) {
            throw new TemplateException('Unable to build a URL segment.');
        }

        return implode('-', $Words[0]);
    }

    private static function Text(string|\Stringable|null $Value): string {

        $Text = (string) $Value;
        if (preg_match('//u', $Text) !== 1) {
            throw new TemplateException('Invalid UTF-8 text.');
        }

        return $Text;
    }

    private static function Lowercase(string $Text): string {

        if (function_exists('mb_strtolower')) {
            return mb_strtolower($Text, 'UTF-8');
        }
        if (function_exists('transliterator_transliterate')) {
            $Lower = transliterator_transliterate('Lower', $Text);
            if ($Lower !== false) {
                return $Lower;
            }
        }

        return strtolower($Text);
    }

    private static function Length(string $Text): int {

        $Length = function_exists('grapheme_strlen') ? grapheme_strlen($Text) : preg_match_all('/\X/u', $Text);
        if (!is_int($Length)) {
            throw new TemplateException('Unable to count graphemes.');
        }

        return $Length;
    }

    private static function Prefix(string $Text, int $Limit): string {

        if (function_exists('grapheme_substr')) {
            $Prefix = grapheme_substr($Text, 0, $Limit);
            if ($Prefix === false) {
                throw new TemplateException('Unable to truncate text.');
            }

            return $Prefix;
        }

        // [EN] Stop at the boundary without building an array for the entire input.
        // [FR] S’arrêter à la limite sans créer un tableau pour tout le texte.
        $Offset = 0;
        for ($Index = 0; $Index < $Limit; ++$Index) {
            if (preg_match('/\G\X/u', $Text, $Match, 0, $Offset) !== 1) {
                throw new TemplateException('Unable to truncate text.');
            }
            $Offset += strlen($Match[0]);
        }

        return substr($Text, 0, $Offset);
    }
}
