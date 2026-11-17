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
namespace GalacticShrine\Odyssey\Compiler;

use GalacticShrine\Odyssey\Lexer\Lexer;
use GalacticShrine\Odyssey\Parser\Parser;

/** 
 * Parses template source into safe structured instructions.
 * 
 * Analyse le code source du modèle pour le transformer en instructions structurées et sûres.
 */
final class Compiler {

    public function Compile(string $Source): CompiledTemplate {
        
        return (new Parser())->Parse((new Lexer())->Tokenize($Source));
    }
}
