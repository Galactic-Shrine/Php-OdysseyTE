<?php
declare(strict_types=1);
namespace GalacticShrine\Odyssey\Parser;

use GalacticShrine\Odyssey\Compiler\CompiledTemplate;
use GalacticShrine\Odyssey\Exception\SyntaxException;
use GalacticShrine\Odyssey\Lexer\Token;

/** Small, explicit Twig-like subset: output, if/else, for, include, plugins. */
final class Parser
{
    /** @var list<Token> */
    private array $Tokens = [];
    private int $Position = 0;
    /** @var array<string,bool> */
    private array $Plugins = [];

    /** @param list<Token> $Tokens */
    public function Parse(array $Tokens): CompiledTemplate
    {
        $this->Tokens = $Tokens;
        $this->Position = 0;
        $this->Plugins = [];
        [$Instructions, $Stop] = $this->ParseBody([]);
        if ($Stop !== null) { throw new SyntaxException('Unexpected template terminator: ' . $Stop); }
        return new CompiledTemplate($Instructions, array_keys($this->Plugins));
    }

    /** @param list<string> $Ends @return array{0:list<array<string,mixed>>,1:?string} */
    private function ParseBody(array $Ends): array
    {
        $Instructions = [];
        while (isset($this->Tokens[$this->Position])) {
            $Token = $this->Tokens[$this->Position++];
            if ($Token->Type === 'text') {
                $Instructions[] = ['op' => 'text', 'value' => $Token->Value];
                continue;
            }
            if ($Token->Type === 'output') {
                if ($Token->Value === '') { throw new SyntaxException('Empty output expression.'); }
                $Instructions[] = ['op' => 'output', 'expr' => $Token->Value];
                continue;
            }
            $Command = preg_match('/\A([a-z]+)\b/', $Token->Value, $NameMatch) ? $NameMatch[1] : '';
            if (in_array($Command, $Ends, true)) { return [$Instructions, $Command]; }
            if ($Command === 'if') {
                $Condition = trim(substr($Token->Value, 2));
                if ($Condition === '') { throw new SyntaxException('if requires an expression.'); }
                [$Then, $Stop] = $this->ParseBody(['else', 'endif']);
                $Otherwise = [];
                if ($Stop === 'else') {
                    [$Otherwise, $Stop] = $this->ParseBody(['endif']);
                }
                if ($Stop !== 'endif') { throw new SyntaxException('Unclosed if block.'); }
                $Instructions[] = ['op' => 'if', 'expr' => $Condition, 'then' => $Then, 'else' => $Otherwise];
                continue;
            }
            if ($Command === 'for') {
                if (!preg_match('/\Afor\s+([A-Za-z_][A-Za-z0-9_]*)\s+in\s+(.+)\z/s',
                    $Token->Value, $Match)) {
                    throw new SyntaxException('Invalid for syntax: use for item in items.');
                }
                [$Body, $Stop] = $this->ParseBody(['endfor']);
                if ($Stop !== 'endfor') { throw new SyntaxException('Unclosed for block.'); }
                $Instructions[] = ['op' => 'for', 'var' => $Match[1], 'expr' => trim($Match[2]), 'body' => $Body];
                continue;
            }
            if ($Command === 'include') {
                $Expr = trim(substr($Token->Value, strlen('include')));
                if ($Expr === '') { throw new SyntaxException('include requires an expression.'); }
                $Instructions[] = ['op' => 'include', 'expr' => $Expr];
                continue;
            }
            if ($Command === 'plugins') {
                $LiteralList = trim(substr($Token->Value, strlen('plugins')));
                if (!preg_match('/\A\[\s*(?:(?:"[a-z][a-z0-9_.-]*"|\'[a-z][a-z0-9_.-]*\')(?:\s*,\s*(?:"[a-z][a-z0-9_.-]*"|\'[a-z][a-z0-9_.-]*\'))*)?\s*\]\z/D', $LiteralList)) {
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
}
