<?php
declare(strict_types=1);
namespace GalacticShrine\Odyssey\Compiler;

/** Safe structured representation, never PHP code or unserialized objects. */
final readonly class CompiledTemplate
{
    /** @param list<array<string,mixed>> $Instructions @param list<string> $RequiredPlugins */
    public function __construct(
        public array $Instructions,
        public array $RequiredPlugins,
        public ?string $Parent = null,
    ) {}
}
