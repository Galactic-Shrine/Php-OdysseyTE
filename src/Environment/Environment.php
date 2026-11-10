<?php
declare(strict_types=1);
namespace GalacticShrine\Odyssey\Environment;

use GalacticShrine\Odyssey\Compiler\Compiler;
use GalacticShrine\Odyssey\Compiler\CompiledTemplate;
use GalacticShrine\Odyssey\Exception\TemplateException;
use GalacticShrine\Odyssey\Loader\LoaderInterface;
use GalacticShrine\Odyssey\Plugin\PluginManager;
use GalacticShrine\Odyssey\Runtime\Markup;
use GalacticShrine\Odyssey\Runtime\Renderer;

/** Independent Odyssey TE environment. No Twig, Symfony or Ender required. */
final class Environment
{
    /** @var array<string,array{hash:string,compiled:CompiledTemplate}> */
    private array $Compiled = [];
    /** @var array<string,\Closure> */
    private array $Filters;
    private readonly PluginManager $Plugins;

    public function __construct(
        private readonly LoaderInterface $Loader,
        private readonly bool $StrictVariables = true,
        private readonly int $MaxIncludeDepth = 20,
        private readonly int $MaxLoopIterations = 10000,
        ?PluginManager $Plugins = null,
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

    public function Plugins(): PluginManager { return $this->Plugins; }

    public function RegisterFilter(string $Name, \Closure $Filter): void
    {
        if (!preg_match('/\A[a-z][a-z0-9_]*\z/D', $Name) || isset($this->Filters[$Name])) {
            throw new \InvalidArgumentException('Invalid or duplicate filter: ' . $Name);
        }
        $this->Filters[$Name] = $Filter;
    }

    /** @param array<string,mixed> $Context */
    public function Render(string $Name, array $Context = []): string
    {
        return $this->RenderNested($Name, $Context, [], []);
    }

    /** @param array<string,mixed> $Context */
    public function RenderString(string $Source, array $Context = []): string
    {
        $Compiled = (new Compiler())->Compile($Source);
        $Filters = $this->BuildFilters($Compiled->RequiredPlugins, []);
        return (new Renderer($this, $this->StrictVariables, $this->MaxLoopIterations))
            ->Execute($Compiled->Instructions, $Context, $Filters, ['<inline>']);
    }

    /** @internal Called by the renderer for template includes.
     * @param array<string,mixed> $Context @param list<string> $Stack
     * @param array<string,\Closure> $ParentFilters */
    public function RenderNested(string $Name, array $Context, array $Stack, array $ParentFilters): string
    {
        if (in_array($Name, $Stack, true)) { throw new TemplateException('Cyclic template include: ' . $Name); }
        if (count($Stack) >= $this->MaxIncludeDepth) { throw new TemplateException('Include depth limit exceeded.'); }
        $Source = $this->Loader->GetSource($Name);
        $Hash = hash('sha256', $Source);
        if (!isset($this->Compiled[$Name]) || $this->Compiled[$Name]['hash'] !== $Hash) {
            $this->Compiled[$Name] = ['hash' => $Hash, 'compiled' => (new Compiler())->Compile($Source)];
        }
        $Compiled = $this->Compiled[$Name]['compiled'];
        $Filters = $this->BuildFilters($Compiled->RequiredPlugins, $ParentFilters);
        return (new Renderer($this, $this->StrictVariables, $this->MaxLoopIterations))
            ->Execute($Compiled->Instructions, $Context, $Filters, [...$Stack, $Name]);
    }

    public function ClearCache(): void { $this->Compiled = []; }

    /** @param list<string> $Names @param array<string,\Closure> $Parent
     * @return array<string,\Closure> */
    private function BuildFilters(array $Names, array $Parent): array
    {
        $Filters = [...$this->Filters, ...$Parent];
        foreach ($this->Plugins->SelectedFilters($Names) as $Name => $Filter) {
            if (isset($Filters[$Name]) && $Filters[$Name] !== $Filter) {
                throw new TemplateException('Plugin filter conflicts with existing filter: ' . $Name);
            }
            $Filters[$Name] = $Filter;
        }
        return $Filters;
    }
}
