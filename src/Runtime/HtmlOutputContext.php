<?php declare(strict_types=1);

namespace GalacticShrine\Odyssey\Runtime;

/**
 * [EN] Conservative guard for notices, shared by every fragment of a single render.
 * [FR] Garde les bandeaux hors des balises et du texte brut, même entre deux fragments.
 * This is not a general-purpose HTML sanitizer or a contextual escaper.
 */
final class HtmlOutputContext {

    private ?string $Tag = null;
    private ?string $Quote = null;
    private ?string $Raw = null;

    public function CanDisplay(): bool {

        return $this->Tag === null && $this->Raw === null;
    }

    public function Append(string $Text): void {

        $Length = strlen($Text);
        for ($At = 0; $At < $Length;) {
            if ($this->Raw !== null) {
                $End = $this->Raw === '!--' ? '-->' : '</' . $this->Raw . '>';
                $Close = stripos($Text, $End, $At);
                if ($Close === false) { return; }
                $At = $Close + strlen($End);
                $this->Raw = null;
                continue;
            }
            if ($this->Tag === null) {
                $Open = strpos($Text, '<', $At);
                if ($Open === false) { return; }
                $At = $Open + 1;
                $this->Tag = '';
                continue;
            }
            $Char = $Text[$At++];
            if ($this->Quote !== null) {
                if ($Char === $this->Quote) { $this->Quote = null; }
            } elseif ($Char === '"' || $Char === "'") {
                $this->Quote = $Char;
            } elseif ($Char === '>') {
                if (preg_match('~\A(script|style|title|textarea|xmp|iframe|noembed|noframes|noscript|plaintext)(?:[\s/]|$)~i', $this->Tag, $Match)) {
                    $this->Raw = strtolower($Match[1]);
                }
                $this->Tag = null;
            } elseif (strlen($this->Tag) < 16) {
                $this->Tag .= $Char;
                if ($this->Tag === '!--') {
                    $this->Raw = '!--';
                    $this->Tag = null;
                }
            }
        }
    }
}
