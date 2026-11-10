<?php
declare(strict_types=1);
namespace GalacticShrine\Odyssey\Loader;

use GalacticShrine\Odyssey\Exception\SecurityException;
use GalacticShrine\Odyssey\Exception\TemplateException;

/** A realpath boundary prevents traversal and symlink escapes. */
final class FilesystemLoader implements LoaderInterface
{
    private readonly string $Root;

    public function __construct(string $Directory)
    {
        $Resolved = realpath($Directory);
        if ($Resolved === false || !is_dir($Resolved)) {
            throw new \InvalidArgumentException('Template directory does not exist.');
        }
        $this->Root = rtrim($Resolved, DIRECTORY_SEPARATOR);
    }

    public function GetSource(string $Name): string
    {
        if ($Name === '' || str_contains($Name, "\0") || str_contains($Name, '\\')
            || str_starts_with($Name, '/') || preg_match('/\A[A-Za-z]:/', $Name)
            || preg_match('#(?:\A|/)\.\.?(/|\z)#', $Name)) {
            throw new SecurityException('Unsafe template name.');
        }
        $Resolved = realpath($this->Root . DIRECTORY_SEPARATOR . $Name);
        if ($Resolved === false || !is_file($Resolved)) {
            throw new TemplateException('Template not found: ' . $Name);
        }
        $Prefix = $this->Root . DIRECTORY_SEPARATOR;
        $IsChild = DIRECTORY_SEPARATOR === '\\'
            ? strncasecmp($Resolved, $Prefix, strlen($Prefix)) === 0
            : str_starts_with($Resolved, $Prefix);
        if (!$IsChild) {
            throw new SecurityException('Template resolves outside the template directory.');
        }
        $Source = file_get_contents($Resolved);
        if ($Source === false) { throw new TemplateException('Unable to read template: ' . $Name); }
        return $Source;
    }
}
