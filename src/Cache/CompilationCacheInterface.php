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
namespace GalacticShrine\Odyssey\Cache;

use GalacticShrine\Odyssey\Compiler\CompiledTemplate;

interface CompilationCacheInterface {

    public function Get(string $Name, string $Hash): ?CompiledTemplate;

    public function Put(string $Name, string $Hash, CompiledTemplate $Compiled): void;
    
    public function Clear(): void;
}
