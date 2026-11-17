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
namespace GalacticShrine\Odyssey\Loader;

use GalacticShrine\Odyssey\Exception\TemplateException;

final class ArrayLoader implements LoaderInterface {

    /** @param array<string,string> $Templates */
    public function __construct(private array $Templates = []) {

    }

    public function Set(string $Name, string $Source): void {

        $this->Templates[$Name] = $Source;
    }

    public function GetSource(string $Name): string {
        
        return $this->Templates[$Name] ?? throw new TemplateException('Template not found: ' . $Name);
    }
}
