<?php
declare(strict_types=1);
namespace GalacticShrine\Odyssey\Compiler;

use GalacticShrine\Odyssey\Lexer\Lexer;
use GalacticShrine\Odyssey\Parser\Parser;

/** Parses template source into safe structured instructions. */
final class Compiler
{
    public function Compile(string $Source): CompiledTemplate
    {
        return (new Parser())->Parse((new Lexer())->Tokenize($Source));
    }
}
