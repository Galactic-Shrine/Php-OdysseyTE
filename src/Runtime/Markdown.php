<?php declare(strict_types=1);

namespace GalacticShrine\Odyssey\Runtime;

/**
 * [EN] A small Markdown subset with fixed tags. No raw HTML, link destinations or external resources.
 * [FR] Sous-ensemble Markdown à balises fixes, sans HTML brut, cible de lien ni ressource externe.
 *
 * @internal
 */
final class Markdown {

    public static function Render(string $Text): string {

        $Blocks = [];
        $Lines = [];
        $Mode = '';
        $Language = '';
        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $Text)) as $Line) {
            if ($Mode === 'code') {
                if (rtrim($Line) === '```') {
                    self::Flush($Blocks, $Mode, $Lines, $Language);
                } else {
                    $Lines[] = $Line;
                }
                continue;
            }

            if (preg_match('/\A```[ \t]*([a-z0-9][a-z0-9_+#.-]{0,31})?[ \t]*\z/iD', $Line, $Match)) {
                self::Flush($Blocks, $Mode, $Lines, $Language);
                $Language = $Match[1] ?? '';
                $Mode = 'code';
            } elseif (trim($Line) === '') {
                self::Flush($Blocks, $Mode, $Lines, $Language);
            } elseif (preg_match('/\A(#{1,6})[ \t]+(.+)\z/D', $Line, $Match)) {
                self::Flush($Blocks, $Mode, $Lines, $Language);
                $Tag = 'h' . strlen($Match[1]);
                $Blocks[] = '<' . $Tag . '>' . self::Inline($Match[2]) . '</' . $Tag . '>';
            } else {
                $List = preg_match('/\A[-*+][ \t]+(.+)\z/D', $Line, $Match) === 1;
                $Next = $List ? 'list' : 'paragraph';
                if ($Mode !== $Next) {
                    self::Flush($Blocks, $Mode, $Lines, $Language);
                    $Mode = $Next;
                }
                $Lines[] = $List ? '<li>' . self::Inline($Match[1]) . '</li>' : self::Inline($Line);
            }
        }
        self::Flush($Blocks, $Mode, $Lines, $Language);

        return implode("\n", $Blocks);
    }

    private static function Flush(array &$Blocks, string &$Mode, array &$Lines, string $Language): void {

        if ($Mode === '') {
            return;
        }
        $Body = implode("\n", $Lines);
        $Blocks[] = match ($Mode) {
            'code' => FormattedText::Code($Body, $Language)->Html(),
            'list' => '<ul>' . $Body . '</ul>',
            'paragraph' => '<p>' . $Body . '</p>',
        };
        $Lines = [];
        $Mode = '';
    }

    private static function Inline(string $Line): string {

        $Escaped = FormattedText::Escape($Line);

        return preg_replace_callback(
            '/`([^`]++)`|\*\*([^*]++)\*\*|\*([^*]++)\*/',
            static function (array $Match): string {
                $Tag = match (count($Match)) {
                    2 => 'code',
                    3 => 'strong',
                    4 => 'em',
                };

                return '<' . $Tag . '>' . $Match[array_key_last($Match)] . '</' . $Tag . '>';
            },
            $Escaped
        ) ?? $Escaped;
    }
}
