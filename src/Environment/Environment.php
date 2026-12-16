<?php declare(strict_types=1);
/*
 * This file is part of Galactic-Shrine\Odyssey.
 *
 * Copyright (c) Galactic-Shrine <support@galactic-shrine.com> and Contributors
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace GalacticShrine\Odyssey\Environment;

use GalacticShrine\Odyssey\Cache\CompilationCacheInterface;
use GalacticShrine\Odyssey\Compiler\Compiler;
use GalacticShrine\Odyssey\Compiler\CompiledTemplate;
use GalacticShrine\Odyssey\Exception\TemplateException;
use GalacticShrine\Odyssey\Loader\LoaderInterface;
use GalacticShrine\Odyssey\Plugin\PluginManager;
use GalacticShrine\Odyssey\Plugin\PluginFallback;
use GalacticShrine\Odyssey\Runtime\Markup;
use GalacticShrine\Odyssey\Runtime\Renderer;

/** 
 * Independent Odyssey environment. Each environment has its own template loader, plugin manager, and compilation cache.
 * 
 * Environnement Independent Odyssey. Chaque environnement dispose de son propre chargeur de modèles, 
 * de son propre gestionnaire de plugins et de son propre cache de compilation.
 */
final class Environment {

    /** @var array<string,array{hash:string,compiled:CompiledTemplate}> */
    private array $Compiled = [];

    /** @var array<string,\Closure> */
    private array $Filters;

    private readonly PluginManager $Plugins;

    public function __construct(
        private readonly LoaderInterface $Loader, private readonly bool $StrictVariables = true, private readonly int $MaxIncludeDepth = 20,
        private readonly int $MaxLoopIterations = 10000, ?PluginManager $Plugins = null, private readonly ?CompilationCacheInterface $CompilationCache = null,
        private readonly ?\Closure $PluginMessage = null,
    ) {

        if ($MaxIncludeDepth < 1 || $MaxLoopIterations < 1) {

            throw new \InvalidArgumentException('Template execution limits must be positive.');
        }

        $this->Plugins = $Plugins ?? new PluginManager();
        $this->Filters = [
            'upper' => static fn (mixed $Value): string => strtoupper((string)$Value),
            'lower' => static fn (mixed $Value): string => strtolower((string)$Value),
            'length' => static fn (mixed $Value): int => is_countable($Value) ? count($Value) : (function_exists('mb_strlen') ? mb_strlen((string)$Value) : (preg_match_all('/./us', (string)$Value) ?: strlen((string)$Value))),
            'default' => static fn (mixed $Value, mixed $Fallback = ''): mixed => $Value === null || $Value === '' ? $Fallback : $Value,
            'escape' => static fn (mixed $Value): Markup => new Markup(htmlspecialchars((string)$Value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8', false)),
        ];
    }

    public function Plugins(): PluginManager {

        return $this->Plugins;
    }

    public function RegisterFilter(string $Name, \Closure $Filter): void {

        if (!preg_match('/\A[a-z][a-z0-9_]*\z/D', $Name) || isset($this->Filters[$Name])) {

            throw new \InvalidArgumentException('Invalid or duplicate filter: ' . $Name);
        }

        $this->Filters[$Name] = $Filter;
    }

    /** @internal The host localizes plain text only. */
    public function PluginMessage(PluginFallback $Reason): string {

        return $this->PluginMessage === null ? $Reason->Message() : ($this->PluginMessage)($Reason);
    }

    /** @param array<string,mixed> $Context */
    public function Render(string $Name, array $Context = []): string {

        return $this->RenderNested($Name, $Context, [], []);
    }

    /** @param array<string,mixed> $Context */
    public function RenderString(string $Source, array $Context = []): string {

        $Compiled = (new Compiler())->Compile($Source);
        $Runner = new Renderer($this, $this->StrictVariables, $this->MaxLoopIterations);

        return $this->RenderCompiled($Compiled, $Context, ['<inline>'], [], $Runner);
    }

    /** 
     * @internal Included templates share the renderer/iteration budget with their caller.
     * @param array<string,mixed> $Context 
     * @param list<string> $Stack
     * @param array<string,\Closure|PluginFallback> $ParentFilters
     */
    public function RenderNested(string $Name, array $Context, array $Stack, array $ParentFilters, ?Renderer $Runner = null): string {

        if (in_array($Name, $Stack, true)) {

            throw new TemplateException('Cyclic template include/extends: ' . $Name);
        }
        if (count($Stack) >= $this->MaxIncludeDepth) {

            throw new TemplateException('Template depth limit exceeded.');
        }
        $Stack[] = $Name;
        $Runner ??= new Renderer($this, $this->StrictVariables, $this->MaxLoopIterations);

        return $this->RenderCompiled($this->GetCompiled($Name), $Context, $Stack, $ParentFilters, $Runner);
    }

    /** 
     * @param array<string,mixed> $Context 
     * @param list<string> $Stack
     * @param array<string,\Closure|PluginFallback> $ParentFilters
     * */
    private function RenderCompiled(
        CompiledTemplate $Compiled, array $Context, array $Stack, array $ParentFilters, Renderer $Runner,
    ): string {

        $Layers = [$Compiled];

        while ($Compiled->Parent !== null) {

            $Name = $Compiled->Parent;

            if (in_array($Name, $Stack, true)) {

                throw new TemplateException('Cyclic template extends/include: ' . $Name);
            }

            if (count($Stack) >= $this->MaxIncludeDepth) {
                
                throw new TemplateException('Template depth limit exceeded.');
            }

            $Stack[] = $Name;
            $Compiled = $this->GetCompiled($Name);
            $Layers[] = $Compiled;
        }

        /** @var array<string,list<list<array<string,mixed>>>> $Blocks */
        $Blocks = [];
        $RequiredPlugins = [];

        foreach ($Layers as $Layer) {

            array_push($RequiredPlugins, ...$Layer->RequiredPlugins);

            foreach ($Layer->Instructions as $Instruction) {

                if ($Instruction['op'] === 'block') {

                    $Blocks[$Instruction['name']][] = $Instruction['body'];
                }
            }
        }

        $Filters = $this->BuildFilters(array_values(array_unique($RequiredPlugins)), $ParentFilters);

        return $Runner->Execute($Compiled->Instructions, $Context, $Filters, $Stack, $Blocks);
    }

    private function GetCompiled(string $Name): CompiledTemplate {

        // Read source on each render for correct invalidation even when a parent layout changes.
        // Lire la source à chaque rendu pour garantir une invalidation correcte, même en cas de modification de la mise en page parente.
        $Source = $this->Loader->GetSource($Name);
        $Hash = hash('sha256', $Source);

        if (($this->Compiled[$Name]['hash'] ?? null) !== $Hash) {
            
            $Compiled = $this->CompilationCache?->Get($Name, $Hash) ?? (new Compiler())->Compile($Source);
            $this->CompilationCache?->Put($Name, $Hash, $Compiled);
            $this->Compiled[$Name] = ['hash' => $Hash, 'compiled' => $Compiled];
        }

        return $this->Compiled[$Name]['compiled'];
    }

    public function ClearCache(): void {

        $this->Compiled = [];
    }

    public function ClearPersistentCache(): void {

        $this->ClearCache();
        $this->CompilationCache?->Clear();
    }

    /** 
     * @param list<string> $Names 
     * @param array<string,\Closure|PluginFallback> $Parent
     * @return array<string,\Closure|PluginFallback>
     */
    private function BuildFilters(array $Names, array $Parent): array {

        $Filters = [...$this->Filters, ...$Parent];

        foreach ($this->Plugins->TemplateFilters($Names) as $Name => $Filter) {

            if (isset($Filters[$Name]) && $Filters[$Name] !== $Filter) {

                throw new TemplateException('Plugin filter conflicts with existing filter: ' . $Name);
            }

            $Filters[$Name] = $Filter;
        }
        
        return $Filters;
    }
}
