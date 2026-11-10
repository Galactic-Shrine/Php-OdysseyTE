<?php
declare(strict_types=1);
namespace GalacticShrine\Odyssey\Runtime;

/** Explicitly trusted markup; callers must never construct this from untrusted HTML. */
final readonly class Markup implements \Stringable
{
    public function __construct(public string $Html) {}
    public function __toString(): string { return $this->Html; }
}
