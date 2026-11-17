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

/** 
 * Safe structured representation, never PHP code or unserialized objects.
 * 
 * Une représentation structurée et sécurisée, jamais du code PHP ni des objets désérialisés.
 */
final readonly class CompiledTemplate {
    
    /** 
     * @param list<array<string,mixed>> $Instructions 
     * @param list<string> $RequiredPlugins
     */
    public function __construct(public array $Instructions, public array $RequiredPlugins, public ?string $Parent = null,) {

    }
}
