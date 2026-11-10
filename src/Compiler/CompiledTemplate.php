<?php
declare(strict_types=1);
namespace GalacticShrine\Odyssey\Compiler;

/** Immutable structured instructions, not eval() or generated PHP source. */
final readonly class CompiledTemplate
{
    /** @param list<array<string,mixed>> $Instructions @param list<string> $RequiredPlugins */
    public function __construct(
        public array $Instructions,
        public array $RequiredPlugins,
    ) {}
}
