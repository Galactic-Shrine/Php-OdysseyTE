<?php declare(strict_types=1);
/*
 * This file is part of Galactic-Shrine\Odyssey.
 *
 * Copyright (c) Galactic-Shrine <support@galactic-shrine.com> and Contributors
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 *
 */
namespace GalacticShrine\Odyssey\Lexer;

use GalacticShrine\Odyssey\Exception\SyntaxException;

/**
 * Lexer for text, output, statements and comments. No PHP execution.
 * 
 * Lexer pour le texte, les résultats, les instructions et les commentaires. Pas d'exécution PHP.
 */
final class Lexer {

    /** @return list<Token> */
    public function Tokenize(string $Source): array {

        $Tokens = [];
        $Pattern = '/\{\{[\s\S]*?\}\}|\{%[\s\S]*?%\}|\{#[\s\S]*?#\}/';
        preg_match_all($Pattern, $Source, $Matches, PREG_OFFSET_CAPTURE);
        $Cursor = 0;

        foreach ($Matches[0] as [$Raw, $Offset]) {

            if ($Offset > $Cursor) {

                $Tokens[] = new Token('text', substr($Source, $Cursor, $Offset - $Cursor), $Cursor);
            }

            $Type = substr($Raw, 0, 2);

            if ($Type !== '{#') {

                $Tokens[] = new Token($Type === '{{' ? 'output' : 'statement',
                    trim(substr($Raw, 2, -2)), $Offset);
            }

            $Cursor = $Offset + strlen($Raw);
        }

        if ($Cursor < strlen($Source)) {

            $Tokens[] = new Token('text', substr($Source, $Cursor), $Cursor);
        }

        // Do not silently render unterminated template directives as literal text.
        // Ne pas rendre silencieusement les directives de modèle non terminées comme du texte littéral.
        foreach ($Tokens as $Token) {

            if ($Token->Type === 'text' && preg_match('/\{(?:\{|%|#)/', $Token->Value)) {

                throw new SyntaxException('Unterminated template directive at offset ' . $Token->Offset);
            }
        }
        
        return $Tokens;
    }
}
