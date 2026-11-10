<?php
declare(strict_types=1);
namespace GalacticShrine\Odyssey\Plugin;

use GalacticShrine\Odyssey\Exception\TemplateException;

/** Registers trusted application-supplied filter closures; no downloads or PHP code loading. */
final class PluginManager
{
    /** @var array<string,array{filters:array<string,\Closure>,enabled:bool}> */
    private array $Plugins = [];

    /** @param array<string,\Closure> $Filters */
    public function Register(string $Name, array $Filters, bool $Enabled = false): void
    {
        if (!preg_match('/\A[a-z][a-z0-9_.-]*\z/D', $Name)) {
            throw new \InvalidArgumentException('Invalid plugin identifier.');
        }
        if (isset($this->Plugins[$Name])) { throw new TemplateException('Plugin already registered: ' . $Name); }
        foreach ($Filters as $Key => $Filter) {
            if (!$Filter instanceof \Closure) { throw new \InvalidArgumentException('Plugin filters must be Closure instances.'); }
            if (!is_string($Key) || !preg_match('/\A[a-z][a-z0-9_]*\z/D', $Key)) {
                throw new \InvalidArgumentException('Invalid plugin filter name.');
            }
        }
        $this->Plugins[$Name] = ['filters' => $Filters, 'enabled' => $Enabled];
    }

    public function Enable(string $Name): void { $this->SetEnabled($Name, true); }
    public function Disable(string $Name): void { $this->SetEnabled($Name, false); }
    public function IsEnabled(string $Name): bool { return $this->Plugins[$Name]['enabled'] ?? false; }

    /** @param list<string> $Names @return array<string,\Closure> */
    public function SelectedFilters(array $Names): array
    {
        $Resolved = [];
        foreach ($Names as $Name) {
            if (!$this->IsEnabled($Name)) { continue; }
            foreach ($this->Plugins[$Name]['filters'] as $FilterName => $Callback) {
                if (isset($Resolved[$FilterName])) {
                    throw new TemplateException('Conflicting plugin filter: ' . $FilterName);
                }
                $Resolved[$FilterName] = $Callback;
            }
        }
        return $Resolved;
    }

    /** @return list<array{name:string,enabled:bool,filters:list<string>}> */
    public function Catalog(): array
    {
        $Items = [];
        foreach ($this->Plugins as $Name => $Plugin) {
            $Items[] = [
                'name' => $Name,
                'enabled' => $Plugin['enabled'],
                'filters' => array_keys($Plugin['filters']),
            ];
        }
        usort($Items, static fn (array $A, array $B): int => strcmp($A['name'], $B['name']));
        return $Items;
    }

    private function SetEnabled(string $Name, bool $Enabled): void
    {
        if (!isset($this->Plugins[$Name])) { throw new TemplateException('Unknown plugin: ' . $Name); }
        $this->Plugins[$Name]['enabled'] = $Enabled;
    }
}
