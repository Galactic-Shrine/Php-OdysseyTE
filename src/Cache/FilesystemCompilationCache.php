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
use GalacticShrine\Odyssey\Exception\TemplateException;

/** 
 * JSON-only cache. No eval(), include, PHP class deserialization or executable template files.
 * 
 * Cache réservé au format JSON. Pas d'eval(), d'inclusion, de désérialisation de classes PHP ni de fichiers de modèles exécutables.
 */
final class FilesystemCompilationCache implements CompilationCacheInterface {

    private const FormatVersion = 1;

    private readonly string $Directory;

    public function __construct(string $Directory) {

        if (!is_dir($Directory) && !@mkdir($Directory, 0700, true) && !is_dir($Directory)) {

            throw new TemplateException('Unable to create Odyssey cache directory.');
        }

        $Real = realpath($Directory);

        if ($Real === false || !is_dir($Real) || !is_writable($Real)) {

            throw new TemplateException('Odyssey cache directory must be writable.');
        }

        $this->Directory = $Real;
    }

    public function Get(string $Name, string $Hash): ?CompiledTemplate {

        $File = $this->Path($Name, $Hash);

        if (!is_file($File)) {
            
            return null;
        }

        $Raw = @file_get_contents($File);

        if ($Raw === false) {
            
            return null;
        }

        try {

            $Data = json_decode($Raw, true, 128, JSON_THROW_ON_ERROR);
        }
        catch (\JsonException) {

            return null;
        }

        if (!is_array($Data) || ($Data['format'] ?? null) !== self::FormatVersion
            || ($Data['hash'] ?? null) !== $Hash || !is_array($Data['instructions'] ?? null)
            || !array_is_list($Data['instructions']) || !is_array($Data['plugins'] ?? null)
            || !array_is_list($Data['plugins']) || !is_null($Data['parent'] ?? null) && !is_string($Data['parent'])) {

            return null;
        }

        foreach ($Data['instructions'] as $Instruction) {

            if (!is_array($Instruction) || !is_string($Instruction['op'] ?? null)) {

                return null;
            }
        }
        foreach ($Data['plugins'] as $Plugin) {

            if (!is_string($Plugin)) {

                return null;
            }
        }

        return new CompiledTemplate($Data['instructions'], $Data['plugins'], $Data['parent'] ?? null);
    }

    public function Put(string $Name, string $Hash, CompiledTemplate $Compiled): void {

        $Data = json_encode([
            'format' => self::FormatVersion,
            'hash' => $Hash,
            'instructions' => $Compiled->Instructions,
            'plugins' => $Compiled->RequiredPlugins,
            'parent' => $Compiled->Parent,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        $Target = $this->Path($Name, $Hash);
        $Temporary = tempnam($this->Directory, '.odyssey-');

        if ($Temporary === false) {

            throw new TemplateException('Unable to create temporary compilation cache file.');
        }

        try {

            if (file_put_contents($Temporary, $Data, LOCK_EX) !== strlen($Data)) {

                throw new TemplateException('Unable to write compiled template cache.');
            }

            @chmod($Temporary, 0600);
            // Windows cannot always rename over an existing file: the hashed content is identical.
            if (!@rename($Temporary, $Target) && !is_file($Target)) {

                throw new TemplateException('Unable to publish compiled template cache.');
            }
        } 
        finally {
            if (is_file($Temporary)) {

                @unlink($Temporary); 
            }
        }
    }

    public function Clear(): void {

        foreach (glob($this->Directory . DIRECTORY_SEPARATOR . '*.json') ?: [] as $Path) {

            if (is_file($Path) && !@unlink($Path)) {

                throw new TemplateException('Unable to remove compilation cache entry.');
            }
        }
    }

    private function Path(string $Name, string $Hash): string {
        
        return $this->Directory . DIRECTORY_SEPARATOR . hash('sha256', $Name . "\0" . $Hash) . '.json';
    }
}
