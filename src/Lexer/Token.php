<?php
declare(strict_types=1);
namespace GalacticShrine\Odyssey\Lexer;

final readonly class Token
{
    public function __construct(
        public string $Type,
        public string $Value,
        public int $Offset,
    ) {}
}
