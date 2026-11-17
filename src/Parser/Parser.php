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
namespace GalacticShrine\Odyssey\Parser;

use GalacticShrine\Odyssey\Compiler\CompiledTemplate;
use GalacticShrine\Odyssey\Exception\SyntaxException;
use GalacticShrine\Odyssey\Lexer\Token;

/** 
 * A deliberately limited, non-executable Twig-like syntax.
 * 
 * Une syntaxe de type Twig délibérément limitée et non exécutable.
 */
final class Parser {

    /** @var list<Token> */
    private array $Tokens = [];

    private int $Position = 0;

    /** @var array<string,bool> */
    private array $Plugins = [];

    /** @var array<string,bool> */
    private array $Blocks = [];

    private ?string $Parent = null;

    /** @param list<Token> $Tokens */
    public function Parse(array $Tokens): CompiledTemplate {

        $this->Tokens = $Tokens;
        $this->Position = 0;
        $this->Plugins = [];
        $this->Blocks = [];
        $this->Parent = null;
        [$Instructions, $Stop] = $this->ParseBody([], true, false);

        if ($Stop !== null) {
            
            throw new SyntaxException('Unexpected template terminator: ' . $Stop);
        }

        if ($this->Parent !== null) {

            foreach ($Instructions as $Instruction) {

                if ($Instruction['op'] === 'block') { continue; }

                if ($Instruction['op'] === 'text' && trim($Instruction['value']) === '') { continue; }

                throw new SyntaxException('An extending template may only contain blocks and whitespace.');
            }
        }

        return new CompiledTemplate($Instructions, array_keys($this->Plugins), $this->Parent);
    }

    /**
     * @param list<string> $Ends
     * @return array{0:list<array<string,mixed>>,1:?string}
     */
    private function ParseBody(array $Ends, bool $TopLevel = false, bool $InsideBlock = false): array {

        $Instructions = [];

        while (isset($this->Tokens[$this->Position])) {

            $Token = $this->Tokens[$this->Position++];

            if ($Token->Type === 'text') {

                $Instructions[] = ['op' => 'text', 'value' => $Token->Value];
                continue;
            }

            if ($Token->Type === 'output') {

                if ($Token->Value === '') {
                    
                    throw new SyntaxException('Empty output expression.');
                }

                if ($Token->Value === 'parent()') {

                    if (!$InsideBlock) {
                        
                        throw new SyntaxException('parent() is allowed only inside a block.');
                    }

                    $Instructions[] = ['op' => 'parent'];
                } else {

                    $Instructions[] = ['op' => 'output', 'expr' => $Token->Value];
                }

                continue;
            }

            $Command = preg_match('/\A([a-z]+)\b/', $Token->Value, $NameMatch) ? $NameMatch[1] : '';

            if (in_array($Command, $Ends, true)) {

                if ($Token->Value !== $Command) {
                    
                    throw new SyntaxException('Invalid block terminator.');
                }

                return [$Instructions, $Command];
            }

            if ($Command === 'extends') {

                if (!$TopLevel || $this->Parent !== null) { 
                    
                    throw new SyntaxException('extends must appear once at the template top level.');
                }

                $this->Parent = $this->LiteralTemplateName(trim(substr($Token->Value, 7)));
                continue;
            }

            if ($Command === 'block') {

                if (!$TopLevel || !preg_match('/\Ablock\s+([A-Za-z_][A-Za-z0-9_]*)\z/D', $Token->Value, $Match)) {

                    throw new SyntaxException('block must be top level and have a simple name.');
                }

                $Name = $Match[1];

                if (isset($this->Blocks[$Name])) {
                    
                    throw new SyntaxException('Duplicate block name: ' . $Name);
                }
                $this->Blocks[$Name] = true;
                [$Body, $Stop] = $this->ParseBody(['endblock'], false, true);

                if ($Stop !== 'endblock') {
                    
                    throw new SyntaxException('Unclosed block: ' . $Name);
                }

                $Instructions[] = ['op' => 'block', 'name' => $Name, 'body' => $Body];
                continue;
            }

            if ($Command === 'if') {

                $Condition = trim(substr($Token->Value, 2));

                if ($Condition === '') {
                    
                    throw new SyntaxException('if requires an expression.');
                }
                [$Then, $Stop] = $this->ParseBody(['else', 'endif'], false, $InsideBlock);
                $Otherwise = [];

                if ($Stop === 'else') {

                    [$Otherwise, $Stop] = $this->ParseBody(['endif'], false, $InsideBlock);
                }

                if ($Stop !== 'endif') {
                    
                    throw new SyntaxException('Unclosed if block.');
                }

                $Instructions[] = ['op' => 'if', 'expr' => $Condition, 'then' => $Then, 'else' => $Otherwise];
                continue;
            }

            if ($Command === 'for') {

                if (!preg_match('/\Afor\s+([A-Za-z_][A-Za-z0-9_]*)\s+in\s+(.+)\z/s', $Token->Value, $Match)) {

                    throw new SyntaxException('Invalid for syntax: use for item in items.');
                }

                [$Body, $Stop] = $this->ParseBody(['endfor'], false, $InsideBlock);

                if ($Stop !== 'endfor') {
                    
                    throw new SyntaxException('Unclosed for block.');
                }

                $Instructions[] = ['op' => 'for', 'var' => $Match[1], 'expr' => trim($Match[2]), 'body' => $Body];
                continue;
            }

            if ($Command === 'include') {

                $Expr = trim(substr($Token->Value, strlen('include')));

                if ($Expr === '') {
                    
                    throw new SyntaxException('include requires an expression.');
                }

                $Instructions[] = ['op' => 'include', 'expr' => $Expr];
                continue;
            }

            if ($Command === 'component') {

                if (!preg_match('/\Acomponent\s+(["\'])([^"\']+)\1(?:\s+with\s+(.+))?\z/s', $Token->Value, $Match)) {

                    throw new SyntaxException('component requires a literal template name and optional with expression.');
                }

                $Instructions[] = ['op' => 'component', 'name' => $Match[2], 'props' => $Match[3] ?? null];
                continue;
            }

            if ($Command === 'plugins') {

                $LiteralList = trim(substr($Token->Value, strlen('plugins')));
                if (!preg_match('/\A\[\s*(?:(["\'][a-z][a-z0-9_.-]*["\'])(?:\s*,\s*["\'][a-z][a-z0-9_.-]*["\'])*)?\s*\]\z/D', $LiteralList)) {

                    throw new SyntaxException('plugins requires a literal list of simple plugin names.');
                }

                preg_match_all('/["\']([a-z][a-z0-9_.-]*)["\']/', $LiteralList, $Names);

                foreach ($Names[1] as $Name) { $this->Plugins[$Name] = true; }
                continue;
            }

            throw new SyntaxException('Unknown or misplaced directive: ' . $Token->Value);
        }

        return [$Instructions, null];
    }

    private function LiteralTemplateName(string $Expression): string {

        if (!preg_match('/\A(["\'])([^"\']+)\1\z/D', $Expression, $Match)) {

            throw new SyntaxException('extends requires a static quoted template name.');
        }
        
        return $Match[2];
    }
}
