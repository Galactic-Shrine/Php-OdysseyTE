<?php
declare(strict_types=1);
namespace GalacticShrine\Odyssey\Loader;

interface LoaderInterface
{
    public function GetSource(string $Name): string;
}
