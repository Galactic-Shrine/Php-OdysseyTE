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
namespace GalacticShrine\Odyssey\Runtime;

/** 
 * Explicitly trusted markup; callers must never construct this from untrusted HTML.
 * 
 * Balises explicitement fiables ; les appelants ne doivent en aucun cas les créer à partir de code HTML non fiable.
 */
final readonly class Markup implements \Stringable {

    public function __construct(public string $Html) {}

    public function __toString(): string {

        return $this->Html;
    }
}
