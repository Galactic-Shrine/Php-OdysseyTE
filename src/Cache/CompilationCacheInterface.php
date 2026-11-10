<?php
declare(strict_types=1);
namespace GalacticShrine\Odyssey\Cache;

use GalacticShrine\Odyssey\Compiler\CompiledTemplate;

interface CompilationCacheInterface
{
    public function Get(string $Name, string $Hash): ?CompiledTemplate;
    public function Put(string $Name, string $Hash, CompiledTemplate $Compiled): void;
    public function Clear(): void;
}
