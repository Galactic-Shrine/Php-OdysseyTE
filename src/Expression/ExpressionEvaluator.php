<?php declare(strict_types=1);
/*
 * This file is part of Galactic-Shrine\Odyssey.
 *
 * Copyright (c) Galactic-Shrine <support@galactic-shrine.com> and Contributors
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace GalacticShrine\Odyssey\Expression;

use GalacticShrine\Odyssey\Exception\SyntaxException;
use GalacticShrine\Odyssey\Exception\TemplateException;
use GalacticShrine\Odyssey\Plugin\PluginFallback;
use GalacticShrine\Odyssey\Runtime\FilterNames;

/** 
 * Restricted expression evaluator. No eval, function calls, reflection or arbitrary PHP methods.
 * 
 * Évaluateur d'expressions restreint. Pas d'évaluation, d'appels de fonctions, de réflexion ou de méthodes PHP arbitraires.
 */
final class ExpressionEvaluator {

    /** @var list<array{type:string,value:mixed}> */
    private array $Tokens = [];

    private int $Position = 0;

    /** @var array<string,mixed> */
    private array $Context = [];

    /** @var array<string,\Closure|PluginFallback> */
    private array $Filters = [];

    public private(set) ?PluginFallback $Unavailable = null;
    public private(set) bool $Direct = false;

    /** 
     * @param array<string,mixed> $Context 
     * @param array<string,\Closure|PluginFallback> $Filters
     */
    public function Evaluate(string $Expression, array $Context, array $Filters, bool $StrictVariables): mixed {

        $this->Unavailable = null;
        $this->Direct = false;
        $this->Tokens = $this->Tokenize($Expression);
        $this->Position = 0;
        $this->Context = $Context;
        $this->Filters = [];
        foreach (FilterNames::Index(array_keys($Filters), []) as $Key => $Entry) {
            $this->Filters[$Key] = $Filters[$Entry['primary']];
        }
        $this->Strict = $StrictVariables;
        $Result = $this->ParseOr();

        if (isset($this->Tokens[$this->Position])) {

            throw new SyntaxException('Unexpected expression token: ' . $this->Tokens[$this->Position]['value']);
        }

        if ($Result instanceof PluginFallback) {
            $this->Unavailable = $Result;
            return null;
        }
        return $Result;
    }

    private bool $Strict = true;

    /** @return list<array{type:string,value:mixed}> */
    private function Tokenize(string $Expression): array {

        $Tokens = [];
        $Length = strlen($Expression);

        for ($At = 0; $At < $Length;) {

            $Char = $Expression[$At];

            if (ctype_space($Char)) {

                ++$At; 
                continue;
            }

            if ($Char === '"' || $Char === "'") {

                $Quote = $Char;
                ++$At;
                $Value = '';
                $Closed = false;

                while ($At < $Length) {

                    $Char = $Expression[$At++];

                    if ($Char === $Quote) { 

                        $Closed = true; 
                        break;
                    }

                    if ($Char === '\\' && $At < $Length) {

                        $Next = $Expression[$At++];
                        $Value .= match ($Next) {

                            'n' => "\n", 'r' => "\r", 't' => "\t",
                            default => $Next,
                        };
                    } else { 

                        $Value .= $Char;
                    }
                }

                if (!$Closed) { 

                    throw new SyntaxException('Unterminated string in expression.');
                }

                $Tokens[] = ['type' => 'string', 'value' => $Value];
                continue;
            }

            $Rest = substr($Expression, $At);

            if (preg_match('/\A-?\d+(?:\.\d+)?/', $Rest, $Match)) {

                $Tokens[] = ['type' => 'number', 'value' => str_contains($Match[0], '.') ? (float)$Match[0] : (int)$Match[0]];
                $At += strlen($Match[0]);
                continue;
            }

            if (preg_match('/\A[A-Za-z_][A-Za-z0-9_]*/', $Rest, $Match)) {

                $Tokens[] = ['type' => 'identifier', 'value' => $Match[0]];
                $At += strlen($Match[0]);
                continue;
            }

            $Two = substr($Rest, 0, 2);

            if (in_array($Two, ['==', '!=', '>=', '<='], true)) {

                $Tokens[] = ['type' => 'symbol', 'value' => $Two];
                $At += 2;
                continue;
            }

            if (str_contains('.|(),<>', $Char)) {

                $Tokens[] = ['type' => 'symbol', 'value' => $Char];
                ++$At;
                continue;
            }

            throw new SyntaxException('Unsupported expression character: ' . $Char);
        }

        return $Tokens;
    }

    private function Match(string $Value): bool {

        if (($this->Tokens[$this->Position]['value'] ?? null) !== $Value) { return false; }

        ++$this->Position;

        return true;
    }

    private function Expect(string $Value): void {

        if (!$this->Match($Value)) {
            
            throw new SyntaxException('Expected expression token: ' . $Value);
        }
    }

    private function ExpectIdentifier(): string {

        $Token = $this->Tokens[$this->Position] ?? null;
        
        if ($Token === null || $Token['type'] !== 'identifier') {

            throw new SyntaxException('Expected identifier in expression.');
        }

        ++$this->Position;

        return $Token['value'];
    }

    private function ParseOr(): mixed {

        $Value = $this->ParseAnd();

        while ($this->Match('or')) {

            $Other = $this->ParseAnd();
            $Value = self::Neutral($Value) || self::Neutral($Other);
        }

        return $Value;
    }

    private function ParseAnd(): mixed {

        $Value = $this->ParseNot();

        while ($this->Match('and')) {

            $Other = $this->ParseNot();
            $Value = self::Neutral($Value) && self::Neutral($Other);
        }

        return $Value;
    }

    private function ParseNot(): mixed {

        if ($this->Match('not')) {

            return !self::Neutral($this->ParseNot());
        }

        return $this->ParseCompare();
    }

    private function ParseCompare(): mixed {

        $Value = $this->ParseFilter();

        while (in_array($this->Tokens[$this->Position]['value'] ?? null, ['==','!=','>','<','>=','<='], true)) {

            $Operator = $this->Tokens[$this->Position++]['value'];
            $Value = self::Neutral($Value);
            $Right = self::Neutral($this->ParseFilter());

            $Value = match ($Operator) {

                '==' => $Value === $Right,
                '!=' => $Value !== $Right,
                '>' => $Value > $Right,
                '<' => $Value < $Right,
                '>=' => $Value >= $Right,
                '<=' => $Value <= $Right,
            };
        }

        return $Value;
    }

    private static function Neutral(mixed $Value): mixed {

        return $Value instanceof PluginFallback ? null : $Value;
    }

    private function ParseFilter(): mixed {

        $Start = $this->Position;
        $Value = $this->ParsePrimary();

        while ($this->Match('|')) {

            $Name = $this->ExpectIdentifier();
            $Filter = $this->Filters[FilterNames::Key($Name)] ?? throw new TemplateException('Unavailable filter: ' . $Name);
            $Args = [];

            if ($this->Match('(')) {

                if (!$this->Match(')')) {

                    do {

                        $Args[] = $this->ParseOr();
                    }
                    while ($this->Match(','));
                    $this->Expect(')');
                }
            }

            if ($Filter instanceof PluginFallback) {
                $Value = $Filter;
            } elseif ($Value instanceof PluginFallback && $Filter !== ($this->Filters['default'] ?? null)) {
                // Never pass an internal reason or a fabricated value into a typed callback.
                continue;
            } else {
                foreach ($Args as $Argument) {
                    if ($Argument instanceof PluginFallback) {
                        $Value = $Argument;
                        continue 2;
                    }
                }
                $Value = $Filter(self::Neutral($Value), ...$Args);
            }
            if ($Value instanceof PluginFallback && $Start === 0 && !isset($this->Tokens[$this->Position])) {
                $this->Direct = true;
            }
        }

        return $Value;
    }
    
    private function ParsePrimary(): mixed {

        if ($this->Match('(')) {

            $Value = $this->ParseOr();
            $this->Expect(')');

            return $Value;
        }

        $Token = $this->Tokens[$this->Position] ?? null;

        if ($Token === null) {

            throw new SyntaxException('Missing expression value.');
        }

        ++$this->Position;

        if ($Token['type'] === 'string' || $Token['type'] === 'number') {
            
            return $Token['value'];
        }

        if ($Token['type'] !== 'identifier') {
            
            throw new SyntaxException('Unexpected expression token.');
        }

        $Name = $Token['value'];

        if ($Name === 'true') {

            return true;
        }

        if ($Name === 'false') {
            
            return false;
        }

        if ($Name === 'null') {
            
            return null;
        }

        if (($this->Tokens[$this->Position]['value'] ?? null) === '(') {

            throw new SyntaxException('Calling PHP functions or methods from templates is not supported.');
        }

        $Value = $this->Resolve($this->Context, $Name);

        while ($this->Match('.')) {
            
            $Value = $this->Resolve($Value, $this->ExpectIdentifier());
        }

        return $Value;
    }

    private function Resolve(mixed $Subject, string $Key): mixed {

        if (is_array($Subject) && array_key_exists($Key, $Subject)) {
            
            return $Subject[$Key];
        }

        // Only public properties of objects explicitly supplied in the view context.
        // Seules les propriétés publiques des objets explicitement fournis dans le contexte de la vue.
        if (is_object($Subject)) {

            $Visible = get_object_vars($Subject);

            if (array_key_exists($Key, $Visible)) {

                return $Visible[$Key];
            }
        }

        if ($this->Strict) {
            
            throw new TemplateException('Undefined template variable/property: ' . $Key);
        }
        
        return null;
    }
}
