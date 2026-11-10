<?php
declare(strict_types=1);
namespace GalacticShrine\Odyssey\Runtime;

use GalacticShrine\Odyssey\Environment\Environment;
use GalacticShrine\Odyssey\Exception\TemplateException;
use GalacticShrine\Odyssey\Expression\ExpressionEvaluator;

/** Interpreter for safe instructions; does not execute PHP from a template. */
final class Renderer
{
    private int $TotalIterations = 0;
    public function __construct(
        private readonly Environment $Environment,
        private readonly bool $StrictVariables,
        private readonly int $MaxIterations,
    ) {}

    /**
     * @param list<array<string,mixed>> $Instructions
     * @param array<string,mixed> $Context
     * @param array<string,\Closure> $Filters
     * @param list<string> $Stack
     * @param array<string,list<list<array<string,mixed>>>> $BlockChains
     */
    public function Execute(
        array $Instructions, array $Context, array $Filters, array $Stack,
        array $BlockChains = [], ?string $CurrentBlock = null, int $BlockPosition = 0,
    ): string {
        $Output = '';
        foreach ($Instructions as $Instruction) {
            switch ($Instruction['op']) {
                case 'text':
                    $Output .= $Instruction['value'];
                    break;
                case 'output':
                    $Value = $this->Evaluate($Instruction['expr'], $Context, $Filters);
                    if ($Value instanceof Markup) {
                        $Output .= $Value->Html;
                    } elseif ($Value === null) {
                        // Null is rendered as empty text.
                    } elseif (is_scalar($Value) || $Value instanceof \Stringable) {
                        $Output .= htmlspecialchars((string)$Value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8', false);
                    } else {
                        throw new TemplateException('Cannot render non-scalar output; choose a field or filter.');
                    }
                    break;
                case 'if':
                    $Chosen = $this->Evaluate($Instruction['expr'], $Context, $Filters)
                        ? $Instruction['then'] : $Instruction['else'];
                    $Output .= $this->Execute($Chosen, $Context, $Filters, $Stack, $BlockChains, $CurrentBlock, $BlockPosition);
                    break;
                case 'for':
                    $Items = $this->Evaluate($Instruction['expr'], $Context, $Filters);
                    if (!is_array($Items) && !$Items instanceof \Traversable) {
                        throw new TemplateException('for requires an array or iterable.');
                    }
                    $Count = 0;
                    foreach ($Items as $Item) {
                        if (++$this->TotalIterations > $this->MaxIterations) {
                            throw new TemplateException('Template iteration limit exceeded.');
                        }
                        $Next = $Context;
                        $Next[$Instruction['var']] = $Item;
                        $Next['loop'] = ['index' => ++$Count, 'index0' => $Count - 1, 'first' => $Count === 1];
                        $Output .= $this->Execute($Instruction['body'], $Next, $Filters, $Stack, $BlockChains, $CurrentBlock, $BlockPosition);
                    }
                    break;
                case 'include':
                    $Name = $this->Evaluate($Instruction['expr'], $Context, $Filters);
                    if (!is_string($Name)) { throw new TemplateException('Include name must be a string.'); }
                    $Output .= $this->Environment->RenderNested($Name, $Context, $Stack, $Filters, $this);
                    break;
                case 'component':
                    $Props = $Instruction['props'] === null ? [] : $this->Evaluate($Instruction['props'], $Context, $Filters);
                    if (!is_array($Props)) { throw new TemplateException('Component props must be an associative array.'); }
                    $Output .= $this->Environment->RenderNested($Instruction['name'], $Props, $Stack, $Filters, $this);
                    break;
                case 'block':
                    $Name = $Instruction['name'];
                    $Chain = $BlockChains[$Name] ?? [$Instruction['body']];
                    $Output .= $this->Execute($Chain[0], $Context, $Filters, $Stack, $BlockChains, $Name, 0);
                    break;
                case 'parent':
                    if ($CurrentBlock === null || !isset($BlockChains[$CurrentBlock][$BlockPosition + 1])) {
                        throw new TemplateException('parent() requires a parent block implementation.');
                    }
                    $Output .= $this->Execute(
                        $BlockChains[$CurrentBlock][$BlockPosition + 1], $Context, $Filters, $Stack,
                        $BlockChains, $CurrentBlock, $BlockPosition + 1,
                    );
                    break;
                default:
                    throw new TemplateException('Unrecognized compiled instruction.');
            }
        }
        return $Output;
    }

    /** @param array<string,mixed> $Context @param array<string,\Closure> $Filters */
    private function Evaluate(string $Expression, array $Context, array $Filters): mixed
    {
        return (new ExpressionEvaluator())->Evaluate($Expression, $Context, $Filters, $this->StrictVariables);
    }
}
