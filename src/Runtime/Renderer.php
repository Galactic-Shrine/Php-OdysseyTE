<?php declare(strict_types=1);
/*
 * This file is part of Galactic-Shrine\Odyssey.
 *
 * Copyright (c) Galactic-Shrine <support@galactic-shrine.com> and Contributors
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace GalacticShrine\Odyssey\Runtime;

use GalacticShrine\Odyssey\Environment\Environment;
use GalacticShrine\Odyssey\Exception\TemplateException;
use GalacticShrine\Odyssey\Expression\ExpressionEvaluator;
use GalacticShrine\Odyssey\Plugin\PluginFallback;

/** 
 * Interpreter for safe instructions; does not execute PHP from a template.
 * 
 * Interpreteur pour les instructions sûres ; n'exécute pas de PHP à partir d'un modèle.
 */
final class Renderer {

    private int $TotalIterations = 0;
    private readonly HtmlOutputContext $Html;

    public function __construct(private readonly Environment $Environment, private readonly bool $StrictVariables, private readonly int $MaxIterations,) {

        $this->Html = new HtmlOutputContext();
    }

    /**
     * @param list<array<string,mixed>> $Instructions
     * @param array<string,mixed> $Context
     * @param array<string,\Closure|PluginFallback> $Filters
     * @param list<string> $Stack
     * @param array<string,list<list<array<string,mixed>>>> $BlockChains
     */
    public function Execute(array $Instructions, array $Context, array $Filters, array $Stack, array $BlockChains = [], ?string $CurrentBlock = null, 
    int $BlockPosition = 0,): string {

        $Output = '';

        foreach ($Instructions as $Instruction) {

            switch ($Instruction['op']) {

                case 'text':

                    $this->Html->Append($Instruction['value']);
                    $Output .= $Instruction['value'];
                    break;

                case 'output':

                    $Value = $this->Evaluate($Instruction, $Context, $Filters);

                    if ($Value instanceof FormattedText) {
                        $Value = $this->Html->CanDisplay() ? new Markup($Value->Html()) : null;
                    }
                    if ($Value instanceof Markup) {

                        $this->Html->Append($Value->Html);
                        $Output .= $Value->Html;
                    } elseif ($Value === null) {

                        // Null is rendered as empty text.
                        // Null est rendu comme texte vide.
                    } elseif (is_scalar($Value) || $Value instanceof \Stringable) {

                        $Escaped = htmlspecialchars(
                            string: (string)$Value, 
                            flags: ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 
                            encoding: 'UTF-8', 
                            double_encode: false
                        );
                        $this->Html->Append($Escaped);
                        $Output .= $Escaped;
                    } else {

                        throw new TemplateException('Cannot render non-scalar output; choose a field or filter.');
                    }
                    break;

                case 'if':

                    $Chosen = $this->Evaluate($Instruction, $Context, $Filters)
                        ? $Instruction['then'] : $Instruction['else'];
                    $Output .= $this->Execute(
                        Instructions: $Chosen, 
                        Context: $Context, 
                        Filters: $Filters, 
                        Stack: $Stack, 
                        BlockChains: $BlockChains, 
                        CurrentBlock: $CurrentBlock, 
                        BlockPosition: $BlockPosition
                    );
                    break;

                case 'for':

                    $Items = $this->Evaluate($Instruction, $Context, $Filters);
                    if ($Items instanceof PluginFallback) { break; }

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
                        $Output .= $this->Execute(
                            Instructions: $Instruction['body'], 
                            Context: $Next, 
                            Filters: $Filters, 
                            Stack: $Stack, 
                            BlockChains: $BlockChains,
                            CurrentBlock: $CurrentBlock, 
                            BlockPosition: $BlockPosition
                        );
                    }
                    break;

                case 'include':

                    $Name = $this->Evaluate($Instruction, $Context, $Filters);
                    if ($Name instanceof PluginFallback) { break; }

                    if (!is_string($Name)) {
                        
                        throw new TemplateException('Include name must be a string.');
                    }
                    $Output .= $this->Environment->RenderNested($Name, $Context, $Stack, $Filters, $this);
                    break;

                case 'component':

                    $Props = $Instruction['props'] === null ? [] : $this->Evaluate($Instruction, $Context, $Filters);
                    if ($Props instanceof PluginFallback) { break; }

                    if (!is_array($Props)) {
                        
                        throw new TemplateException('Component props must be an associative array.');
                    }
                    $Output .= $this->Environment->RenderNested(
                        Name: $Instruction['name'], 
                        Context: $Props, 
                        Stack: $Stack, 
                        ParentFilters: $Filters, 
                        Runner: $this
                    );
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
                        Instructions: $BlockChains[$CurrentBlock][$BlockPosition + 1], 
                        Context: $Context, 
                        Filters: $Filters, 
                        Stack: $Stack,
                        BlockChains: $BlockChains, 
                        CurrentBlock: $CurrentBlock, 
                        BlockPosition: $BlockPosition + 1
                    );
                    break;

                default:
                    throw new TemplateException('Unrecognized compiled instruction.');
            }
        }

        return $Output;
    }

    private function Evaluate(array $Instruction, array $Context, array $Filters): mixed {

        $Evaluator = new ExpressionEvaluator();
        $Value = $Evaluator->Evaluate($Instruction['expr'] ?? $Instruction['props'], $Context, $Filters, $this->StrictVariables);
        $Reason = $Evaluator->Unavailable;
        if ($Reason === null) { return $Value; }
        if ($Instruction['op'] === 'if') { return false; }
        if ($Instruction['op'] !== 'output') { return $Reason; }
        if (!$Evaluator->Direct || !$this->Html->CanDisplay()) { return null; }

        $Message = htmlspecialchars($this->Environment->PluginMessage($Reason), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        return new Markup('<span class="odyssey-plugin-notice" role="status"><span aria-hidden="true">ⓘ</span> '
            . $Message . '</span>');
    }
}
