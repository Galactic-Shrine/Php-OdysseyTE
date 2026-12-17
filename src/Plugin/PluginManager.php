<?php declare(strict_types=1);
/*
 * This file is part of Galactic-Shrine\Odyssey.
 *
 * Copyright (c) Galactic-Shrine <support@galactic-shrine.com> and Contributors
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace GalacticShrine\Odyssey\Plugin;

use GalacticShrine\Odyssey\Exception\TemplateException;
use GalacticShrine\Odyssey\Runtime\FilterNames;

/**
 * Trusted callbacks only. Manifests are data, never executable plugin installers.
 * State transitions are validated on a copy before any live flags change.
 * 
 * Uniquement les callbacks fiables. Les manifestes sont des données, jamais des programmes d'installation de plugins exécutables.
 * Les transitions d'état sont validées sur une copie avant toute modification des indicateurs en production.
 */
final class PluginManager {

    /** @var array<string,array{manifest:PluginManifest,filters:array<string,\Closure>,enabled:bool,maintenance?:bool,settings:array<string,mixed>}> */
    private array $Plugins = [];

    /** @var array<string,array{label:string,primary:string,plugin:string}> */
    private array $FilterIndex = [];
    /** @var \WeakMap<object,array<string,true>> Names only, never retain a host or its callbacks. */
    private \WeakMap $Hosts;
    private array $Maintenance = [];
    private array $Removed = [];

    public function __construct(private readonly ?string $PhpVersion = null, private readonly string $OdysseyVersion = '0.1.0',) {

        $this->Hosts = new \WeakMap();
    }

    /** @internal Each environment has its own global filters but may share this manager. */
    public function ReserveFilters(object $Host, array $Keys): void {

        $Names = array_fill_keys($Keys, true);
        if (array_intersect_key($Names, $this->FilterIndex)) {
            throw new \InvalidArgumentException('A global filter conflicts with a plugin filter.');
        }
        $this->Hosts[$Host] = $Names;
    }

    private function PrepareFilters(string $Plugin, array $Names, array $Aliases): array {

        $Index = FilterNames::Index($Names, $Aliases);
        $Native = FilterNames::Index(array_keys(FilterNames::NATIVE_ALIASES), FilterNames::NATIVE_ALIASES);
        if (array_intersect_key($Index, $Native)) {
            throw new \InvalidArgumentException('A plugin filter conflicts with a native filter.');
        }
        if (array_intersect_key($Index, $this->FilterIndex)) {
            throw new \InvalidArgumentException('Duplicate plugin filter or alias.');
        }
        foreach ($this->Hosts as $Reserved) {
            if (array_intersect_key($Index, $Reserved)) {
                throw new \InvalidArgumentException('Plugin filter conflicts with a global filter.');
            }
        }
        return array_map(static fn (array $Entry): array => $Entry + ['plugin' => $Plugin], $Index);
    }

    /** 
     * Backward-compatible registration API from Odyssey alpha.1 and alpha.2.
     * 
     * API d'enregistrement compatible avec les versions alpha.1 et alpha.2 d'Odyssey.
     * @param array<string,\Closure> $Filters
     * @param array<string,list<string>> $Aliases
     */
    public function Register(string $Name, array $Filters, bool $Enabled = false, array $Aliases = []): void {

        $this->RegisterManifest(new PluginManifest($Name, '0.1.0'), $Filters, $Enabled, $Aliases);
    }

    /**
     * @param array<string,\Closure> $Filters
     * @param array<string,list<string>> $Aliases
     */
    public function RegisterManifest(PluginManifest $Manifest, array $Filters = [], bool $Enabled = false, array $Aliases = []): void {

        if (isset($this->Plugins[$Manifest->Name]) || isset($this->Removed[$Manifest->Name])) {

            throw new TemplateException('Plugin already registered: ' . $Manifest->Name);
        }

        if (!$Manifest->IsCompatible($this->PhpVersion, $this->OdysseyVersion)) {

            throw new TemplateException('Incompatible plugin: ' . $Manifest->Name);
        }

        foreach ($Filters as $Name => $Filter) {

            if (!is_string($Name) || !$Filter instanceof \Closure) {

                throw new \InvalidArgumentException('Plugin filters must be named Closure instances.');
            }
        }

        $Name = $Manifest->Name;
        $Index = $this->PrepareFilters($Name, array_keys($Filters), $Aliases);
        $this->Plugins[$Name] = [
            'manifest' => $Manifest,
            'filters' => $Filters,
            'enabled' => false,
            'settings' => $Manifest->ValidateSettings([]),
        ];

        if ($Enabled) {

            try {

                $this->Enable($Name);
            } 
            catch (\Throwable $Error) {
                
                unset($this->Plugins[$Name]);
                throw $Error;
            }
        }
        $this->FilterIndex += $Index;
    }

    /**
     * [EN] Reserve former names without installing code or inventing a manifest.
     * [FR] Réserve les anciens noms sans installer de code ni créer de faux manifeste.
     * @param list<string> $Filters
     * @param array<string,list<string>> $Aliases
     */
    public function DeclareRemoved(string $Name, array $Filters, array $Aliases = []): void {

        PluginManifest::CheckName($Name);
        if (isset($this->Plugins[$Name]) || isset($this->Removed[$Name]) || $Filters === []) {
            throw new \InvalidArgumentException('Expected an absent plugin with known filters.');
        }
        $Index = $this->PrepareFilters($Name, $Filters, $Aliases);
        $this->Removed[$Name] = true;
        $this->FilterIndex += $Index;
    }

    /**
     * [EN] Leaving maintenance never enables code.
     * [FR] La sortie de maintenance ne réactive aucun code.
     */
    public function SetMaintenance(string $Name, bool $Active = true): void {

        $this->Entry($Name);
        if ($Active) {
            $this->Disable($Name);
            $this->Maintenance[$Name] = true;
        } else {
            unset($this->Maintenance[$Name]);
        }
    }

    public function Manifest(string $Name): PluginManifest {

        return $this->Entry($Name)['manifest'];
    }

    /**
     * [EN] Maintenance remains active while either the host or the stored state requires it.
     * [FR] La maintenance reste active tant que l’hôte ou l’état enregistré l’impose.
     */
    public function IsInMaintenance(string $Name): bool {

        return isset($this->Maintenance[$Name]) || ($this->Plugins[$Name]['maintenance'] ?? false);
    }

    /**
     * [EN] Identifies only former references explicitly declared by the host.
     * [FR] Identifie uniquement les anciennes références déclarées par l’hôte.
     */
    public function IsRemoved(string $Name): bool {

        return isset($this->Removed[$Name]);
    }

    public function Enable(string $Name): void {
        
        $this->EnableMany([$Name]);
    }

    /** 
     * Dependencies are activated in topological order, with no partial mutation on error.
     * 
     * Les dépendances sont activées dans l'ordre topologique, sans mutation partielle en cas d'erreur.
     * @param list<string> $Names
     */
    public function EnableMany(array $Names): void {

        $States = array_map(static fn (array $Item): bool => $Item['enabled'], $this->Plugins);
        $Visiting = [];
        $Visit = function (string $Name) use (&$Visit, &$States, &$Visiting): void {

            $Entry = $this->Entry($Name);

            if ($this->IsInMaintenance($Name)) {
                throw new TemplateException('Plugin in maintenance: ' . $Name);
            }

            if (($Visiting[$Name] ?? false) === true) {

                throw new TemplateException('Cyclic plugin dependency: ' . $Name);
            }

            if ($States[$Name]) { return; }

            $Visiting[$Name] = true;

            foreach ($Entry['manifest']->Dependencies as $Dependency => $Constraint) {

                $Dep = $this->Entry($Dependency);

                if (!VersionConstraint::Satisfies($Dep['manifest']->Version, $Constraint)) {

                    throw new TemplateException('Incompatible dependency: ' . $Dependency);
                }

                $Visit($Dependency);
            }

            unset($Visiting[$Name]);
            $States[$Name] = true;
        };

        foreach ($Names as $Name) {

            if (!is_string($Name)) {
                
                throw new \InvalidArgumentException('Invalid plugin identifier.');
            }
            $Visit($Name);
        }

        foreach ($States as $Name => $Enabled) {

            $this->Plugins[$Name]['enabled'] = $Enabled;
        }
    }

    /** 
     * A disabled dependency cannot strand enabled dependents.
     * 
     * Une dépendance désactivée ne peut pas laisser des dépendants activés.
     */
    public function Disable(string $Name, bool $Cascade = false): void {

        $this->Entry($Name);
        $Remove = [$Name => true];

        do {

            $Changed = false;

            foreach ($this->Plugins as $Other => $Entry) {

                if (!$Entry['enabled'] || isset($Remove[$Other])) { continue; }

                foreach ($Entry['manifest']->Dependencies as $Dependency => $_) {

                    if (isset($Remove[$Dependency])) {

                        if (!$Cascade) {

                            throw new TemplateException('Enabled dependent plugin: ' . $Other);
                        }
                        $Remove[$Other] = true;
                        $Changed = true;
                        break;
                    }
                }
            }
        }
        
        while ($Changed);

        foreach ($Remove as $Target => $_) {

            $this->Plugins[$Target]['enabled'] = false;
        }
    }

    public function IsEnabled(string $Name): bool {
        
        return $this->Plugins[$Name]['enabled'] ?? false;
    }

    /** @param array<string,mixed> $Values */
    public function Configure(string $Name, array $Values): void {

        $this->Plugins[$Name]['settings'] = $this->Manifest($Name)->ValidateSettings($Values);
    }

    /** @return array<string,mixed> */
    public function Settings(string $Name): array {
        
        return $this->Entry($Name)['settings'];
    }

    /** 
     * @param list<string> $Names 
     * @return array<string,\Closure>
     */
    public function SelectedFilters(array $Names): array {

        $Resolved = [];

        foreach ($Names as $Name) {

            if (!is_string($Name) || !$this->IsEnabled($Name)) { continue; }

            foreach ($this->FilterIndex as $Binding) {
                if ($Binding['plugin'] !== $Name) { continue; }
                $FilterName = $Binding['label'];

                if (isset($Resolved[$FilterName])) {

                    throw new TemplateException('Conflicting plugin filter: ' . $FilterName);
                }

                $Resolved[$FilterName] = $this->Plugins[$Name]['filters'][$Binding['primary']];
            }
        }

        return $Resolved;
    }

    /**
     * @internal
     * @return array<string,\Closure|PluginFallback>
     */
    public function TemplateFilters(array $Names): array {

        $Selected = array_fill_keys($Names, true);
        $Resolved = [];
        $Bindings = [];
        foreach ($this->FilterIndex as $Key => $Binding) {
            $Name = $Binding['plugin'];
            if (!isset($Selected[$Name])) { continue; }
            $Primary = $Binding['primary'];
            // Recheck at invocation: an earlier trusted filter may have disabled this plugin.
            $Resolved[$Key] = $Bindings[$Name][$Primary] ??= $this->Fallback($Name) ?? fn (mixed ...$Arguments): mixed =>
                $this->Fallback($Name) ?? ($this->Plugins[$Name]['filters'][$Primary])(...$Arguments);
        }
        return $Resolved;
    }

    private function Fallback(string $Name): ?PluginFallback {

        return match (true) {
            isset($this->Removed[$Name]) => PluginFallback::Removed,
            $this->IsInMaintenance($Name) => PluginFallback::Maintenance,
            !$this->IsEnabled($Name) => PluginFallback::Disabled,
            default => null,
        };
    }

    /**
     * [EN] Exports installed plugins and administrative maintenance flags, excluding host locks.
     * [FR] Exporte les plugins installés et leur maintenance administrative, hors verrous de l’hôte.
     *
     * @return array<string,array{enabled:bool,maintenance?:bool,settings:array<string,mixed>}>
     */
    public function ExportStates(): array {

        $States = [];

        foreach ($this->Plugins as $Name => $Plugin) {

            $States[$Name] = ['enabled' => $Plugin['enabled'], 'settings' => $Plugin['settings']];
            if ($Plugin['maintenance'] ?? false) {
                $States[$Name]['maintenance'] = true;
            }
        }

        ksort($States);

        return $States;
    }

    /**
     * [EN] Imports atomically without enabling a disabled dependency or lifting a host lock.
     * [FR] Importe les états en bloc sans activer de dépendance désactivée ni lever un verrou de l’hôte.
     *
     * @param array<string,array{enabled:bool,maintenance?:bool,settings:array<string,mixed>}> $States
     */
    public function ImportStates(array $States): void {

        $Copy = clone $this;

        foreach ($Copy->Plugins as $Name => $_) {

            $Copy->Plugins[$Name]['enabled'] = false;
        }

        $Enabled = [];

        foreach ($States as $Name => $State) {

            if (!is_string($Name) || !is_array($State) 
                || !is_bool($State['enabled'] ?? null) || !is_array($State['settings'] ?? null)) {

                throw new \InvalidArgumentException('Invalid persisted plugin state.');
            }

            $Copy->Configure($Name, $State['settings']);
            if (array_key_exists('maintenance', $State) && (!is_bool($State['maintenance'])
                || ($State['maintenance'] && $State['enabled']))) {
                throw new \InvalidArgumentException('Invalid plugin maintenance state.');
            }
            $Copy->Plugins[$Name]['maintenance'] = $State['maintenance'] ?? false;

            if ($State['enabled']) {
                
                $Enabled[] = $Name;
            }
        }

        $Copy->EnableMany($Enabled);

        foreach ($States as $Name => $State) {

            if (!$State['enabled'] && $Copy->IsEnabled($Name)) {

                throw new TemplateException('Persisted state disables a required plugin: ' . $Name);
            }
        }

        $this->Plugins = $Copy->Plugins;
    }

    /** @return list<array{name:string,version:string,enabled:bool,filters:list<string>,dependencies:array<string,string>,settings:array<string,mixed>,settings_schema:array<string,array<string,mixed>>}> */
    public function Catalog(): array {

        $Items = [];

        foreach ($this->Plugins as $Name => $Plugin) {

            $Items[] = [
                'name' => $Name,
                'version' => $Plugin['manifest']->Version,
                'enabled' => $Plugin['enabled'],
                'filters' => array_keys($Plugin['filters']),
                'dependencies' => $Plugin['manifest']->Dependencies,
                'settings' => $Plugin['settings'],
                'settings_schema' => $Plugin['manifest']->SettingsSchema,
            ];
        }

        usort($Items, static fn (array $A, array $B): int => strcmp($A['name'], $B['name']));

        return $Items;
    }

    /** @return array{manifest:PluginManifest,filters:array<string,\Closure>,enabled:bool,maintenance?:bool,settings:array<string,mixed>} */
    private function Entry(string $Name): array {
        
        return $this->Plugins[$Name] ?? throw new TemplateException('Unknown plugin: ' . $Name);
    }
}
